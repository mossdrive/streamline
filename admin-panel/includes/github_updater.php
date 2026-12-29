<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function github_http_get(string $url, string $token = '', ?string $saveToFile = null): array
{
    $headers = [
        'User-Agent: Streamline-Admin-Updater/1.0',
        'Accept: application/vnd.github+json',
    ];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $fp = null;
        if ($saveToFile !== null) {
            $fp = fopen($saveToFile, 'wb');
            if (!$fp) {
                return ['ok' => false, 'code' => 0, 'error' => 'Unable to open temp file for writing.'];
            }
            curl_setopt($ch, CURLOPT_FILE, $fp);
        } else {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        }

        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($fp) {
            fclose($fp);
        }

        if ($body === false || $code < 200 || $code >= 300) {
            return [
                'ok' => false,
                'code' => $code,
                'error' => $err !== '' ? $err : "GitHub returned HTTP $code" . ($code === 404 ? ' (check repo name, branch, or add a token if the repo is private)' : ''),
                'body' => is_string($body) ? $body : '',
            ];
        }
        return ['ok' => true, 'code' => $code, 'body' => is_string($body) ? $body : ''];
    }

    // Fallback when cURL extension is not enabled
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => 45,
            'ignore_errors' => true,
        ],
    ]);
    $data = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $code = (int)$m[1];
    }
    if ($data === false || $code < 200 || $code >= 300) {
        return ['ok' => false, 'code' => $code, 'error' => "GitHub request failed (HTTP $code)"];
    }
    if ($saveToFile !== null) {
        file_put_contents($saveToFile, $data);
    }
    return ['ok' => true, 'code' => $code, 'body' => $saveToFile ? '' : $data];
}

function github_check_latest(string $repo, string $branch, string $token = ''): array
{
    $repo = trim($repo, " /\t\n\r");
    $branch = trim($branch);
    if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
        return ['ok' => false, 'error' => 'Repository must be in owner/repo format (e.g. mossdrive/streamline).'];
    }
    if ($branch === '') {
        $branch = 'main';
    }

    $url = 'https://api.github.com/repos/' . $repo . '/commits/' . rawurlencode($branch);
    $res = github_http_get($url, $token);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error']];
    }

    $json = json_decode($res['body'], true);
    if (!is_array($json) || empty($json['sha'])) {
        return ['ok' => false, 'error' => 'Unexpected response from GitHub API.'];
    }

    return [
        'ok' => true,
        'sha' => (string)$json['sha'],
        'short_sha' => substr((string)$json['sha'], 0, 7),
        'message' => trim((string)($json['commit']['message'] ?? '')),
        'date' => (string)($json['commit']['committer']['date'] ?? ''),
    ];
}

/**
 * Pulls the latest admin-panel files from GitHub without touching data/ (SQLite DB) or assets/uploads/.
 */
function github_pull_update(string $repo, string $branch, string $subdir = 'admin-panel', string $token = ''): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'PHP ZipArchive extension (php-zip) is required on this server to extract GitHub updates.'];
    }

    $latest = github_check_latest($repo, $branch, $token);
    if (!$latest['ok']) {
        return $latest;
    }

    $appRoot = dirname(__DIR__);
    $tmpZip  = $appRoot . '/data/github-update-' . bin2hex(random_bytes(6)) . '.zip';

    $zipUrl = 'https://api.github.com/repos/' . trim($repo, '/') . '/zipball/' . rawurlencode($branch);
    $dl = github_http_get($zipUrl, $token, $tmpZip);
    if (!$dl['ok']) {
        @unlink($tmpZip);
        return ['ok' => false, 'error' => 'Failed to download archive from GitHub: ' . $dl['error']];
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpZip) !== true) {
        @unlink($tmpZip);
        return ['ok' => false, 'error' => 'Downloaded GitHub archive could not be opened as a ZIP file.'];
    }

    $subdirClean = trim(str_replace('\\', '/', $subdir), '/');
    $updated = 0;
    $skipped = 0;

    // Protected paths that must NEVER be overwritten during an update
    $protectedPrefixes = [
        'data/',
        'assets/uploads/',
    ];

    try {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = str_replace('\\', '/', $zip->getNameIndex($i));
            // Strip top-level GitHub archive folder (e.g. "mossdrive-streamline-abc1234/")
            $slashPos = strpos($entryName, '/');
            if ($slashPos === false) {
                continue;
            }
            $rel = substr($entryName, $slashPos + 1);
            if ($rel === '' || str_ends_with($rel, '/')) {
                continue;
            }

            if ($subdirClean !== '') {
                $prefix = $subdirClean . '/';
                if (!str_starts_with($rel, $prefix)) {
                    continue;
                }
                $rel = substr($rel, strlen($prefix));
            }

            // Prevent directory traversal
            if ($rel === '' || str_contains($rel, '..') || str_starts_with($rel, '/')) {
                continue;
            }

            $isProtected = false;
            foreach ($protectedPrefixes as $prot) {
                if (str_starts_with($rel, $prot)) {
                    $isProtected = true;
                    break;
                }
            }
            if ($isProtected) {
                $skipped++;
                continue;
            }

            $destPath = $appRoot . '/' . $rel;
            $destDir  = dirname($destPath);
            if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
                throw new RuntimeException("Could not create directory: $rel");
            }

            $content = $zip->getFromIndex($i);
            if ($content === false) {
                throw new RuntimeException("Could not read file from archive: $rel");
            }
            if (@file_put_contents($destPath, $content) === false) {
                throw new RuntimeException("Could not write file (check folder permissions): $rel");
            }
            $updated++;
        }
    } catch (Throwable $ex) {
        $zip->close();
        @unlink($tmpZip);
        return ['ok' => false, 'error' => $ex->getMessage()];
    }

    $zip->close();
    @unlink($tmpZip);

    if ($updated === 0) {
        return ['ok' => false, 'error' => "No files found under '$subdirClean/' in $repo ($branch)."];
    }

    set_setting('github_last_sha', $latest['sha']);
    set_setting('github_last_updated', gmdate('Y-m-d H:i:s') . ' UTC');

    return [
        'ok' => true,
        'updated' => $updated,
        'skipped' => $skipped,
        'sha' => $latest['sha'],
        'short_sha' => $latest['short_sha'],
        'message' => $latest['message'],
    ];
}
