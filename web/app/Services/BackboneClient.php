<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * HTTP client for the House Organizing Backbone API (/api/v1).
 *
 * The web app never reads the backbone database or models; every
 * institutional and scenario record comes strictly through this API.
 */
class BackboneClient
{
    public function __construct(
        protected ?string $baseUrl = null,
        protected ?string $branch = null,
    ) {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('services.backbone.url'), '/');
        $this->branch = $branch ?? (string) config('services.backbone.branch', '120-organizing');
    }

    public function branch(): string
    {
        return $this->branch;
    }

    /**
     * List all active full committees with subcommittee counts and 2026 transition stats.
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function committeesOverview(?string $branch = null): array
    {
        return $this->get('/api/v1/committees/overview', [
            'branch' => $branch ?? $this->branch,
        ]);
    }

    /**
     * Fetch the full Committee Workbench payload for one committee and party view (D or R).
     *
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    public function committeeWorkbench(string $committeeId, string $view = 'D', ?string $branch = null): array
    {
        $view = strtoupper($view) === 'R' ? 'R' : 'D';

        return $this->get("/api/v1/committees/{$committeeId}/workbench", [
            'branch' => $branch ?? $this->branch,
            'view' => $view,
        ]);
    }

    /** @return array<string, mixed> */
    protected function get(string $path, array $query = []): array
    {
        try {
            $response = $this->http()->get($path, $query);
        } catch (ConnectionException $e) {
            throw new RuntimeException(
                "Unable to connect to the House Organizing Backbone API at {$this->baseUrl}. Ensure the backbone server is running.",
                previous: $e,
            );
        }

        if ($response->failed()) {
            $message = $response->json('message') ?? "Backbone API returned HTTP {$response->status()}.";
            throw new RuntimeException($message, $response->status());
        }

        return $response->json() ?? [];
    }

    protected function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->timeout(10);
    }
}
