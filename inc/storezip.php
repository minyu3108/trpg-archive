<?php
/** 不依賴 zip 擴充的簡易 zip 寫入器（僅儲存不壓縮；圖片本來就是壓縮格式，文字檔很小） */
class StoreZip {
    private $fh; private $ents = []; private $off = 0; public $count = 0;
    public function __construct($path) {
        $this->fh = fopen($path, 'wb');
        if (!$this->fh) throw new Exception('無法建立暫存檔');
    }
    private function dos() {
        $t = getdate();
        $y = max(1980, $t['year']);
        return [($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2), (($y - 1980) << 9) | ($t['mon'] << 5) | $t['mday']];
    }
    private function put($name, $crc, $size, $src, $isFile) {
        if ($this->count >= 65000 || $size > 0xFFFFFFF0 || $this->off > 0xFFFFFFF0) throw new Exception('檔案數量或總大小超過 zip 格式上限，請分批匯出（縮小範圍）');
        list($tm, $dt) = $this->dos();
        $name = str_replace('\\', '/', $name);
        $hdr = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $tm, $dt, $crc, $size, $size, strlen($name), 0) . $name;
        fwrite($this->fh, $hdr);
        if ($isFile) {
            $in = fopen($src, 'rb');
            if (!$in) throw new Exception('讀不到檔案：' . $name);
            stream_copy_to_stream($in, $this->fh);
            fclose($in);
        } else {
            fwrite($this->fh, $src);
        }
        $this->ents[] = [$name, $crc, $size, $tm, $dt, $this->off];
        $this->off += strlen($hdr) + $size;
        $this->count++;
    }
    public function addFile($abs, $name) {
        $this->put($name, hexdec(hash_file('crc32b', $abs)), filesize($abs), $abs, true);
    }
    public function addFromString($name, $data) {
        $this->put($name, (int)sprintf('%u', crc32($data)), strlen($data), $data, false);
    }
    public function close() {
        $start = $this->off; $cd = '';
        foreach ($this->ents as $e) {
            $cd .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $e[3], $e[4], $e[1], $e[2], $e[2], strlen($e[0]), 0, 0, 0, 0, 0, $e[5]) . $e[0];
        }
        fwrite($this->fh, $cd . pack('VvvvvVVv', 0x06054b50, 0, 0, count($this->ents), count($this->ents), strlen($cd), $start, 0));
        fclose($this->fh);
    }
}

/**
 * 不依賴 zip 擴充的簡易 zip 讀取器（回檔用）。支援不壓縮與 deflate 壓縮，介面和 ZipArchive 用到的部分相同。
 */
class MiniZip {
    public $numFiles = 0;
    private $fh; private $ents = []; private $byName = [];
    public function open($path) {
        $this->fh = @fopen($path, 'rb');
        if (!$this->fh) return false;
        $size = filesize($path);
        $tail = min($size, 65557);
        fseek($this->fh, $size - $tail);
        $buf = fread($this->fh, $tail);
        $p = strrpos($buf, "PK\x05\x06");
        if ($p === false || strlen($buf) - $p < 22) return false;
        $e = unpack('vdisk/vcdisk/vn1/vn/Vcdsize/Vcdoff', substr($buf, $p + 4, 16));
        fseek($this->fh, $e['cdoff']);
        $cd = fread($this->fh, $e['cdsize']);
        $o = 0;
        for ($i = 0; $i < $e['n'] && $o + 46 <= strlen($cd); $i++) {
            if (substr($cd, $o, 4) !== "PK\x01\x02") return false;
            $h = unpack('vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/viattr/Veattr/Voff', substr($cd, $o + 4, 42));
            $name = substr($cd, $o + 46, $h['nlen']);
            $this->ents[] = ['name' => $name, 'method' => $h['method'], 'csize' => $h['csize'], 'off' => $h['off']];
            $this->byName[$name] = count($this->ents) - 1;
            $o += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
        }
        $this->numFiles = count($this->ents);
        return true;
    }
    public function getNameIndex($i) { return isset($this->ents[$i]) ? $this->ents[$i]['name'] : false; }
    private function raw($i) {
        $en = $this->ents[$i];
        fseek($this->fh, $en['off']);
        $lh = fread($this->fh, 30);
        if (strlen($lh) < 30 || substr($lh, 0, 4) !== "PK\x03\x04") return false;
        $l = unpack('vnlen/velen', substr($lh, 26, 4));
        fseek($this->fh, $en['off'] + 30 + $l['nlen'] + $l['elen']);
        return $en;
    }
    public function getFromName($name) {
        if (!isset($this->byName[$name])) return false;
        $en = $this->raw($this->byName[$name]);
        if (!$en) return false;
        $d = $en['csize'] > 0 ? fread($this->fh, $en['csize']) : '';
        if ($en['method'] === 8) return @gzinflate($d);
        return $en['method'] === 0 ? $d : false;
    }
    public function getStream($name) {
        if (!isset($this->byName[$name])) return false;
        $en = $this->raw($this->byName[$name]);
        if (!$en) return false;
        $out = fopen('php://temp/maxmemory:4194304', 'w+b');
        if ($en['method'] === 0) {
            $left = $en['csize'];
            while ($left > 0 && !feof($this->fh)) { $c = fread($this->fh, min(1048576, $left)); if ($c === '' || $c === false) break; fwrite($out, $c); $left -= strlen($c); }
        } elseif ($en['method'] === 8) {
            $d = @gzinflate(fread($this->fh, $en['csize']));
            if ($d === false) { fclose($out); return false; }
            fwrite($out, $d);
        } else { fclose($out); return false; }
        rewind($out);
        return $out;
    }
    public function close() { if ($this->fh) fclose($this->fh); $this->fh = null; }
}
