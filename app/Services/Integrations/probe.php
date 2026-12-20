<?php

use App\Services\Integrations\AuthenticatedSmtp;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__, 3).'/vendor/autoload.php';

try {
    $data = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if ($argv[1] === 'dns') {
        $addresses = [];
        foreach ([DNS_A => 'ip', DNS_AAAA => 'ipv6'] as $type => $key) {
            $records = dns_get_record($data['host'].'.', $type);
            if ($records === false) {
                exit(1);
            }
            array_push($addresses, ...array_column($records, $key));
        }
        echo json_encode($addresses, JSON_THROW_ON_ERROR);
    } elseif ($argv[1] === 'smtp') {
        echo AuthenticatedSmtp::deliver($data);
    }
} catch (Throwable) {
    exit(1);
}
