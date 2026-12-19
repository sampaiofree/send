<?php

namespace App\Services\Documents;

use Endroid\QrCode\QrCode as Code;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class QrCode
{
    public function url(string $token): string
    {
        $base = config('documents.verification_url') ?? config('app.url');
        throw_unless(Str::isUuid($token) && is_string($base) && filter_var($base, FILTER_VALIDATE_URL) && in_array(parse_url($base, PHP_URL_SCHEME), ['http', 'https'], true) && parse_url($base, PHP_URL_QUERY) === null && parse_url($base, PHP_URL_FRAGMENT) === null && parse_url($base, PHP_URL_USER) === null, InvalidArgumentException::class);

        return rtrim($base, '/').'/demo-verification/'.$token;
    }

    public function certificateUrl(string $token): string
    {
        $demo = $this->url($token);

        return str_replace('/demo-verification/'.$token, '/certificate-verification/'.$token, $demo);
    }

    public function png(string $token): string
    {
        return $this->encode($this->url($token));
    }

    public function encode(string $url): string
    {
        throw_unless(filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true), InvalidArgumentException::class);

        return (new PngWriter)->write(new Code($url, size: 300, margin: 24))->getString();
    }
}
