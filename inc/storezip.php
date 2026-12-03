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
