<?php

declare(strict_types=1);

namespace App\Support\Uji;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Klien pengirim permintaan untuk uji data dummy.
 *
 * Dua mode pengiriman:
 *  - internal (default): permintaan diproses langsung oleh kernel Laravel
 *    melalui `app()->handle(Request::create(...))` sehingga tidak membutuhkan
 *    server web yang berjalan. Foto dikirim sebagai `UploadedFile` multipart
 *    agar `ImageProcessor` benar-benar diuji.
 *  - eksternal (`--http=URL`): permintaan HTTP sungguhan ke server yang
 *    berjalan.
 */
final class UjiHttpClient
{
    public function __construct(private readonly ?string $baseUrl = null) {}

    public function isExternal(): bool
    {
        return $this->baseUrl !== null;
    }

    /**
     * @param  array{token?:string|null, json?:array<string,mixed>|null, form?:array<string,mixed>, query?:array<string,mixed>, files?:array<string,mixed>}  $options
     * @return array{status:int, json:mixed, body:string}
     */
    public function request(string $method, string $uri, array $options = []): array
    {
        try {
            return $this->isExternal()
                ? $this->sendExternal($method, $uri, $options)
                : $this->sendInternal($method, $uri, $options);
        } catch (Throwable $e) {
            return ['status' => 0, 'json' => null, 'body' => 'Kesalahan transport: '.$e->getMessage()];
        }
    }

    /**
     * @param  array{token?:string|null, json?:array<string,mixed>|null, form?:array<string,mixed>, query?:array<string,mixed>, files?:array<string,mixed>}  $options
     * @return array{status:int, json:mixed, body:string}
     */
    private function sendInternal(string $method, string $uri, array $options): array
    {
        $json = $options['json'] ?? null;
        $form = $options['form'] ?? [];
        $query = $options['query'] ?? [];
        $files = $options['files'] ?? [];
        $token = $options['token'] ?? null;

        $target = $uri;
        if ($query !== []) {
            $target .= (str_contains($target, '?') ? '&' : '?').http_build_query($query);
        }

        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => '127.0.0.1',
        ];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $content = null;
        $parameters = $form;

        if ($files !== []) {
            $server['CONTENT_TYPE'] = 'multipart/form-data; boundary=----uji-dummy';
            $parameters = $json ?? $form;
        } elseif ($json !== null) {
            $server['CONTENT_TYPE'] = 'application/json';
            $content = (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $parameters = $json;
        }

        // Pastikan guard lama tidak tersisa antar permintaan (Sanctum meng-cache user).
        app('auth')->forgetGuards();

        $request = Request::create(
            $target,
            strtoupper($method),
            $parameters,
            [],
            $files,
            $server,
            $content
        );

        $response = app()->handle($request);
        $body = $this->content($response);

        return [
            'status' => $response->getStatusCode(),
            'json' => $this->decode($body),
            'body' => $body,
        ];
    }

    /**
     * @param  array{token?:string|null, json?:array<string,mixed>|null, form?:array<string,mixed>, query?:array<string,mixed>, files?:array<string,mixed>}  $options
     * @return array{status:int, json:mixed, body:string}
     */
    private function sendExternal(string $method, string $uri, array $options): array
    {
        $url = rtrim((string) $this->baseUrl, '/').'/'.ltrim($uri, '/');
        $request = Http::acceptJson();

        $token = $options['token'] ?? null;
        if ($token !== null) {
            $request = $request->withToken($token);
        }
        if (($options['query'] ?? []) !== []) {
            $request = $request->withQueryParameters($options['query']);
        }

        $files = $options['files'] ?? [];
        if ($files !== []) {
            foreach ($files as $field => $value) {
                $list = is_array($value) ? $value : [$value];
                /** @var UploadedFile $file */
                foreach ($list as $file) {
                    $handle = fopen($file->getRealPath(), 'rb');
                    if ($handle !== false) {
                        $request = $request->attach($field, $handle, $file->getClientOriginalName());
                    }
                }
            }
            $payload = $this->flatten($options['json'] ?? $options['form'] ?? []);
            $response = $request->post($url, $payload);
        } elseif (($options['json'] ?? null) !== null) {
            $response = $request->send($method, $url, ['json' => $options['json']]);
        } else {
            $response = $request->send($method, $url, ['form_params' => $options['form'] ?? []]);
        }

        $body = $response->body();

        return [
            'status' => $response->status(),
            'json' => $this->decode($body),
            'body' => $body,
        ];
    }

    /** Ratakan array bersarang menjadi notasi bracket (untuk multipart Guzzle). */
    private function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';
            if (is_array($value)) {
                $out += $this->flatten($value, $name);

                continue;
            }
            $out[$name] = $value;
        }

        return $out;
    }

    private function content(mixed $response): string
    {
        if ($response instanceof StreamedResponse) {
            ob_start();
            $response->sendContent();

            return (string) ob_get_clean();
        }

        return (string) $response->getContent();
    }

    private function decode(string $body): mixed
    {
        if ($body === '') {
            return null;
        }
        $decoded = json_decode($body, true);

        return $decoded;
    }
}
