<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class Deezer
{
    public function genres(): array
    {
        $genres = $this->request('genre')['data'] ?? null;
        abort_unless(is_array($genres), 503, 'Некорректный список жанров Deezer.');

        return collect($genres)->filter(fn ($genre) => is_numeric($genre['id'] ?? null)
            && $genre['id'] > 0 && is_string($genre['name'] ?? null) && trim($genre['name']) !== '')
            ->values()->all();
    }

    /** @return list<int> */
    public function genreTracks(int $genre): array
    {
        $tracks = $this->request("chart/{$genre}/tracks", ['limit' => 80])['data'] ?? null;
        abort_unless(is_array($tracks), 503, 'Некорректный ответ жанрового чарта Deezer.');

        return collect($tracks)->pluck('id')->filter(fn ($id) => is_numeric($id) && $id > 0)
            ->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @return list<array{id: int, rank: int}> */
    public function themeTracks(string $keyword): array
    {
        $tracks = $this->request('search', ['q' => $keyword, 'order' => 'RANKING', 'limit' => 40])['data'] ?? null;
        abort_unless(is_array($tracks), 503, 'Некорректный ответ поиска Deezer.');
        $keyword = Str::lower($keyword);

        return collect($tracks)
            ->filter(fn ($track) => is_numeric($track['id'] ?? null) && $track['id'] > 0
                && is_string($track['title'] ?? null) && Str::contains(Str::lower($track['title']), $keyword))
            ->map(fn (array $track) => ['id' => (int) $track['id'], 'rank' => (int) ($track['rank'] ?? 0)])
            ->values()->all();
    }

    public function search(string $query): array
    {
        $tracks = $this->request('search', ['q' => $query, 'limit' => 15])['data'] ?? null;
        abort_unless(is_array($tracks), 503, 'Некорректный ответ Deezer.');

        return collect($tracks)->filter(fn ($track) => isset($track['id'], $track['title'], $track['artist']['name']))
            ->map(fn ($track) => [
                'id' => (int) $track['id'],
                'title' => $track['title'],
                'artist' => $track['artist']['name'],
                'duration' => isset($track['duration']) ? (int) $track['duration'] : null,
                'cover' => $this->mediaUrl($track['album']['cover_small'] ?? null),
            ])->values()->all();
    }

    public function track(int $id): array
    {
        $track = $this->request("track/{$id}");
        $url = $this->mediaUrl($track['preview'] ?? null);
        abort_unless((int) ($track['id'] ?? 0) === $id && $url, 422, 'Превью этой записи недоступно.');

        return [
            'id' => $id,
            'title' => $track['title'] ?? null,
            'artist' => $track['artist']['name'] ?? null,
            'artists' => $this->creditedArtists($track),
            'playback_url' => $url,
        ];
    }

    public function playback(int $id): string
    {
        return $this->track($id)['playback_url'];
    }

    /** @return list<string> */
    public function trackArtists(int $id): array
    {
        $track = $this->request("track/{$id}");
        abort_unless((int) ($track['id'] ?? 0) === $id, 422, 'Запись недоступна в Deezer.');

        return $this->creditedArtists($track);
    }

    /** @return list<string> */
    private function creditedArtists(array $track): array
    {
        $artists = [$track['artist']['name'] ?? null];
        foreach (is_array($track['contributors'] ?? null) ? $track['contributors'] : [] as $contributor) {
            if (in_array($contributor['role'] ?? null, ['Main', 'Featured'], true)) {
                $artists[] = $contributor['name'] ?? null;
            }
        }

        return collect($artists)->filter(fn ($name) => is_string($name) && trim($name) !== '' && mb_strlen($name) <= 255)
            ->map(trim(...))->unique(fn (string $name) => Str::lower(Str::squish($name)))->values()->all();
    }

    public function readyPreview(int $id): string
    {
        return $this->readyTrack($id)['playback_url'];
    }

    public function readyTrack(int $id): array
    {
        $track = $this->track($id);
        $url = $track['playback_url'];
        try {
            $response = Http::withoutRedirecting()->connectTimeout(3)->timeout(5)->head($url);
        } catch (ConnectionException) {
            abort(503, 'Не удалось загрузить превью. Попробуйте ещё раз.');
        }
        abort_unless($response->successful(), 503, 'Превью недоступно. Попробуйте ещё раз.');

        return $track;
    }

    private function mediaUrl(mixed $url): ?string
    {
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return str_ends_with($host, '.dzcdn.net') || str_ends_with($host, '.deezer.com') ? $url : null;
    }

    private function request(string $path, array $params = []): array
    {
        abort_unless(config('services.deezer.enabled'), 503, 'Интеграция Deezer отключена.');
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(8)->get('https://api.deezer.com/'.$path, $params);
        } catch (ConnectionException) {
            abort(503, 'Не удалось подключиться к Deezer. Попробуйте ещё раз.');
        }
        $data = $response->json();
        abort_if($response->status() === 429 || data_get($data, 'error.code') === 4, 429, 'Слишком много запросов к Deezer.');
        abort_if(data_get($data, 'error.code') === 800 || $response->notFound(), 422, 'Запись недоступна в Deezer.');
        abort_unless($response->successful() && is_array($data) && ! isset($data['error']), 503, 'Deezer временно недоступен.');

        return $data;
    }
}
