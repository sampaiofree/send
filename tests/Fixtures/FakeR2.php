<?php

namespace Tests\Fixtures;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/** Exercise the real Flysystem adapter and AWS request signing without a network connection. */
final class FakeR2
{
    public array $objects = [];

    public array $requests = [];

    public bool $denyWrites = false;

    public function __construct()
    {
        config([
            'filesystems.private_disk' => 'r2',
            'filesystems.r2.account_id' => str_repeat('a', 32),
            'filesystems.r2.bucket_prefix' => 'send-test',
            'filesystems.r2.client.key' => 'fake-key',
            'filesystems.r2.client.secret' => 'fake-secret',
            'filesystems.r2.client.http_handler' => $this,
        ]);
    }

    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        $this->requests[] = $request;
        $path = $request->getUri()->getPath();
        $response = match ($request->getMethod()) {
            'PUT' => $this->denyWrites ? new Response(403) : $this->write($path, (string) $request->getBody()),
            'GET' => isset($this->objects[$path]) ? new Response(200, [], $this->objects[$path]) : new Response(404),
            'DELETE' => $this->delete($path),
        };

        return Create::promiseFor($response);
    }

    private function write(string $path, string $bytes): Response
    {
        $this->objects[$path] = $bytes;

        return new Response(200);
    }

    private function delete(string $path): Response
    {
        unset($this->objects[$path]);

        return new Response(204);
    }
}
