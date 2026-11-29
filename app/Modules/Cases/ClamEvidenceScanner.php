<?php

namespace App\Modules\Cases;

use RuntimeException;

class ClamEvidenceScanner implements EvidenceScanner
{
    public function clean(string $contents): bool
    {
        $socket = @stream_socket_client('tcp://clamav:3310', $number, $error, 2);
        if (! is_resource($socket)) {
            throw new RuntimeException('Evidence scanning is unavailable.');
        }

        try {
            stream_set_timeout($socket, 8);
            $this->write($socket, "zINSTREAM\0");
            foreach (str_split($contents, 8192) as $chunk) {
                $this->write($socket, pack('N', strlen($chunk)).$chunk);
            }
            $this->write($socket, pack('N', 0));
            $reply = stream_get_line($socket, 4096, "\0");
            if ($reply === 'stream: OK') {
                return true;
            }
            if (is_string($reply) && str_starts_with($reply, 'stream: ') && str_ends_with($reply, ' FOUND')) {
                return false;
            }

            throw new RuntimeException('Evidence scanning did not complete.');
        } finally {
            fclose($socket);
        }
    }

    private function write($socket, string $data): void
    {
        while ($data !== '') {
            $written = @fwrite($socket, $data);
            if ($written === false || $written === 0) {
                throw new RuntimeException('Evidence scanning did not complete.');
            }
            $data = substr($data, $written);
        }
    }
}
