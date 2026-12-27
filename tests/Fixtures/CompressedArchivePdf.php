<?php

namespace Tests\Fixtures;

/** Generates a small, deterministic PDF 1.7 without depending on qpdf for test inputs. */
final class CompressedArchivePdf
{
    public static function make(string $catalog = '', int $pages = 1, bool $blank = false, bool $hybrid = false, bool $escaped = false): string
    {
        $bytes = "%PDF-1.7\n%\xe2\xe3\xcf\xd3\n";
        $content = $blank ? '' : 'BT /F1 16 Tf 56 750 Td (Certificado ficticio - Acervo de teste) Tj ET';
        $stream = static fn (string $data) => '/Length '.strlen($data)." >>\nstream\n".$data."\nendstream";
        $first = strlen($bytes);
        $bytes .= "1 0 obj\n<< ".$stream($content)."\nendobj\n";
        $objects = [
            4 => "<< /Type /Catalog /Pages 5 0 R {$catalog} >>",
            5 => '<< /Type /Pages /Count '.$pages.' /Kids ['.implode(' ', array_map(fn ($id) => $id.' 0 R', range(7, 6 + $pages))).'] >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        for ($id = 7; $id <= 6 + $pages; $id++) {
            $objects[$id] = '<< /Type /Page /Parent 5 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 6 0 R >> >> /Contents 1 0 R >>';
        }
        $header = $body = '';
        foreach ($objects as $id => $object) {
            $header .= $id.' '.strlen($body).' ';
            $body .= $object."\n";
        }
        $second = strlen($bytes);
        $type = $escaped ? '/Obj#53tm' : '/ObjStm';
        $bytes .= "2 0 obj\n<< /Type {$type} /N ".count($objects).' /First '.strlen($header).' /Filter /FlateDecode '.$stream(gzcompress($header.$body))."\nendobj\n";
        $third = strlen($bytes);
        $index = pack('CNn', 0, 0, 65535);
        foreach ([$first, $second, $third] as $position) {
            $index .= pack('CNn', 1, $position, 0);
        }
        foreach (array_keys($objects) as $offset => $id) {
            $index .= pack('CNn', 2, 2, $offset);
        }
        $size = 4 + count($objects);
        $trailer = "/Size {$size} /Root 4 0 R";
        $type = $escaped ? '/X#52ef' : '/XRef';
        $bytes .= "3 0 obj\n<< /Type {$type} {$trailer} /W [1 4 2] /Filter /FlateDecode ".$stream(gzcompress($index))."\nendobj\n";
        $start = $third;
        if ($hybrid) {
            $start = strlen($bytes);
            $bytes .= "xref\n0 4\n0000000000 65535 f \n";
            foreach ([$first, $second, $third] as $position) {
                $bytes .= sprintf("%010d 00000 n \n", $position);
            }
            $key = $escaped ? '/XRef#53tm' : '/XRefStm';
            $bytes .= "trailer\n<< {$trailer} {$key} {$third} >>\n";
        }

        return $bytes."startxref\n{$start}\n%%EOF\n";
    }
}
