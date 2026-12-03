<?php

namespace App\Gtfs;

/**
 * Where the GTFS feed comes from: the trufi-association/trufi-app repository,
 * whose tools/gtfs-bolivia-cochabamba/out folder is regenerated from
 * OpenStreetMap by the Trufi team.
 *
 * latestCommit() is the cheap weekly check (one request to the GitHub
 * commits API, ~2 KB); download() fetches the ~20 MB of files and is only
 * called when that commit's SHA differs from the imported one. Files are
 * fetched from raw.githubusercontent.com pinned to the SHA, so a commit
 * landing mid-download can't mix files from two versions.
 */
class GtfsSource {
    /** Files compiled by Compiler, relative to the output folder. */
    public const FILES = [
        'gtfs/agency.txt',
        'gtfs/routes.txt',
        'gtfs/trips.txt',
        'gtfs/stops.txt',
        'gtfs/stop_times.txt',
        'gtfs/shapes.txt',
        'log.json',
        'stops.json',
    ];

    private string $repo;
    private string $path;

    public function __construct(string $repo, string $path) {
        $this->repo = trim($repo, '/');
        $this->path = trim($path, '/');
        if (!preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~iD', $this->repo) ||
            !preg_match('~^[a-z0-9_./-]+$~iD', $this->path) || in_array('..', explode('/', $this->path), true)) {
            throw new \InvalidArgumentException('Repositorio o carpeta GTFS inválidos');
        }
    }

    /**
     * SHA and date of the last commit touching the GTFS folder.
     *
     * @return array{sha: string, date: string}|null null when GitHub couldn't be reached or rate-limited us.
     */
    public function latestCommit(): ?array {
        $url      = 'https://api.github.com/repos/' . $this->repo . '/commits?per_page=1&path=' . rawurlencode($this->path);
        $response = wp_remote_get($url, [
            'timeout' => 15,
            'limit_response_size' => 65536,
            'headers' => [
                'User-Agent' => 'trufi-route-pages',
                'Accept'     => 'application/vnd.github+json',
            ],
        ]);

        if (is_wp_error($response)) {
            error_log('Trufi Route Pages: GTFS commit check failed - ' . $response->get_error_message());
            return null;
        }
        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            error_log('Trufi Route Pages: GTFS commit check failed - GitHub answered ' . $code);
            return null;
        }

        $commits = json_decode(wp_remote_retrieve_body($response), true);
        $sha     = $commits[0]['sha'] ?? '';
        if (!is_string($sha) || !preg_match('/^[0-9a-f]{40}$/', $sha)) {
            error_log('Trufi Route Pages: GTFS commit check failed - unexpected GitHub response');
            return null;
        }

        return ['sha' => $sha, 'date' => (string) ($commits[0]['commit']['committer']['date'] ?? '')];
    }

    /**
     * Downloads every file of FILES at commit $sha into $dir (keeping the
     * gtfs/ subfolder), streaming to disk so the 13 MB shapes.txt never sits
     * in memory.
     *
     * @throws \RuntimeException on the first file that fails.
     */
    public function download(string $sha, string $dir): void {
        if (!preg_match('/^[a-f0-9]{40}$/D', $sha)) throw new \InvalidArgumentException('SHA inválido');
        $deadline = microtime(true) + 90;
        $remainingBytes = 32 * 1024 * 1024;
        foreach (self::FILES as $file) {
            $remainingSeconds = $deadline - microtime(true);
            if ($remainingSeconds <= 0 || $remainingBytes <= 0) {
                throw new \RuntimeException('Se alcanzó el límite de descarga GTFS');
            }
            $limit = min($remainingBytes, 18 * 1024 * 1024);
            $target = $dir . '/' . $file;
            if (!wp_mkdir_p(dirname($target))) throw new \RuntimeException("Directorio no disponible: $file");

            $url      = 'https://raw.githubusercontent.com/' . $this->repo . '/' . $sha . '/' . $this->path . '/' . $file;
            $response = wp_remote_get($url, ['timeout' => $remainingSeconds, 'redirection' => 0, 'stream' => true, 'filename' => $target, 'limit_response_size' => $limit + 1]);

            if (is_wp_error($response)) {
                throw new \RuntimeException("$file: " . $response->get_error_message());
            }
            $code = wp_remote_retrieve_response_code($response);
            $size = is_file($target) ? filesize($target) : false;
            if ($size > $limit) throw new \RuntimeException("Archivo GTFS demasiado grande: $file");
            if ($code !== 200 || !$size) {
                throw new \RuntimeException("$file: HTTP $code");
            }
            $remainingBytes -= $size;
        }
    }
}
