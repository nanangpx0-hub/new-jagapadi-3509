<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;

/** Klien peringatan dini cuaca BMKG: RSS nowcast + detail CAP 1.2 (XML). */
class BmkgAlertClient
{
    /** @return list<array{title: string, link: string, code: string}> */
    public function feed(): array
    {
        $xml = $this->xml((string) config('bmkg.alerts.rss_url'));
        $items = [];
        foreach ($xml->channel->item ?? [] as $item) {
            $link = trim((string) $item->link);
            if (! preg_match('#/([A-Z]{3}\d{8,})_alert\.xml$#', $link, $m)) {
                continue;
            }
            $items[] = ['title' => trim((string) $item->title), 'link' => $link, 'code' => $m[1]];
        }

        return $items;
    }

    /**
     * @return array{identifier: string, event: string, headline: string|null, description: string|null, severity: string|null, urgency: string|null, certainty: string|null, sent: string|null, effective: string|null, expires: string|null, web: string|null, polygons_wkt: list<string>}
     */
    public function detail(string $url): array
    {
        return $this->parseCap($this->body($url));
    }

    /** Uraikan dokumen CAP; poligon "lat,lon lat,lon ..." diubah ke WKT ring "lon lat, ...". */
    public function parseCap(string $body): array
    {
        $xml = $this->load($body);
        $xml->registerXPathNamespace('cap', 'urn:oasis:names:tc:emergency:cap:1.2');
        $text = function (string $path) use ($xml): ?string {
            $nodes = $xml->xpath($path);
            $value = $nodes ? trim((string) $nodes[0]) : '';

            return $value === '' ? null : $value;
        };

        $polygons = [];
        foreach ($xml->xpath('//cap:info/cap:area/cap:polygon') ?: [] as $poly) {
            $points = [];
            foreach (preg_split('/\s+/', trim((string) $poly)) ?: [] as $pair) {
                $parts = explode(',', $pair);
                if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
                    $points[] = ((float) $parts[1]).' '.((float) $parts[0]); // lon lat
                }
            }
            if (count($points) < 3) {
                continue;
            }
            if ($points[0] !== $points[count($points) - 1]) {
                $points[] = $points[0];
            }
            if (count($points) >= 4) {
                $polygons[] = '(('.implode(', ', $points).'))';
            }
        }

        $identifier = $text('//cap:identifier');
        if ($identifier === null) {
            throw new RuntimeException('CAP tanpa identifier');
        }

        return [
            'identifier' => $identifier,
            'event' => $text('//cap:info/cap:event') ?? 'Peringatan dini cuaca',
            'headline' => $text('//cap:info/cap:headline'),
            'description' => $text('//cap:info/cap:description'),
            'severity' => $text('//cap:info/cap:severity'),
            'urgency' => $text('//cap:info/cap:urgency'),
            'certainty' => $text('//cap:info/cap:certainty'),
            'sent' => $text('//cap:sent'),
            'effective' => $text('//cap:info/cap:effective'),
            'expires' => $text('//cap:info/cap:expires'),
            'web' => $text('//cap:info/cap:web'),
            'polygons_wkt' => $polygons,
        ];
    }

    public function throttle(): void
    {
        $ms = (int) config('bmkg.alerts.request_delay_ms', 1100);
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }

    private function xml(string $url): SimpleXMLElement
    {
        return $this->load($this->body($url));
    }

    private function body(string $url): string
    {
        $response = Http::timeout((int) config('bmkg.timeout', 20))
            ->withUserAgent((string) config('bmkg.user_agent'))
            ->retry(2, 2000, throw: false)
            ->get($url);
        if (! $response->successful()) {
            throw new RuntimeException("BMKG peringatan: HTTP {$response->status()} untuk {$url}");
        }

        return $response->body();
    }

    private function load(string $body): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $xml instanceof SimpleXMLElement) {
            throw new RuntimeException('BMKG peringatan: XML tidak valid');
        }

        return $xml;
    }
}
