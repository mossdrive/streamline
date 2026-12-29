<?php
declare(strict_types=1);

function default_content_filter_catalog(): array
{
    return [
        'Videos & Streaming' => [
            'default_enabled' => 0,
            'mimes' => ['video/*', 'application/x-mpegurl', 'application/vnd.apple.mpegurl', 'application/dash+xml'],
        ],
        'Audio & Music Streams' => [
            'default_enabled' => 0,
            'mimes' => ['audio/*'],
        ],
        'Images' => [
            'default_enabled' => 0,
            'mimes' => ['image/*'],
        ],
        'Executables & Installers' => [
            'default_enabled' => 0,
            'mimes' => ['application/x-msdownload', 'application/x-dosexec', 'application/x-msi', 'application/vnd.microsoft.portable-executable'],
        ],
        'Archives (ZIP/RAR/7z)' => [
            'default_enabled' => 0,
            'mimes' => ['application/zip', 'application/x-rar-compressed', 'application/x-7z-compressed', 'application/gzip'],
        ],
        'PDF Documents' => [
            'default_enabled' => 0,
            'mimes' => ['application/pdf'],
        ],
        'Binary Downloads' => [
            'default_enabled' => 0,
            'mimes' => ['application/octet-stream'],
        ],
        'Active Scripts (JavaScript)' => [
            'default_enabled' => 0,
            'mimes' => ['application/javascript', 'text/javascript'],
        ],
        'Legacy Plugins (Flash)' => [
            'default_enabled' => 0,
            'mimes' => ['application/x-shockwave-flash'],
        ],
    ];
}

function default_url_filter_catalog(): array
{
    return [
        'Adult & Explicit Content' => [
            'default_enabled' => 1,
            'domains' => [
                'pornhub.com', 'xvideos.com', 'xnxx.com', 'xhamster.com',
                'redtube.com', 'youporn.com', 'chaturbate.com', 'onlyfans.com',
                'brazzers.com', 'spankbang.com', 'tube8.com', 'eporner.com',
                'livejasmin.com', 'stripchat.com', 'bongacams.com', 'camsoda.com',
            ],
        ],
        'Proxy & VPN Bypass' => [
            'default_enabled' => 1,
            'domains' => [
                'hide.me', 'proxysite.com', 'croxyproxy.com', 'kproxy.com',
                'whoer.net', 'hidester.com', 'blockaway.net', 'plainproxies.com',
                'vpnbook.com', 'hidemyass.com', 'anonymouse.org',
            ],
        ],
        'File Sharing & Torrents' => [
            'default_enabled' => 1,
            'domains' => [
                'thepiratebay.org', '1337x.to', 'yts.mx', 'nyaa.si',
                'limetorrents.lol', 'torrentz2.nz', 'mega.nz', 'mediafire.com',
                'rapidgator.net', 'uploaded.net',
            ],
        ],
        'Gambling & Betting' => [
            'default_enabled' => 0,
            'domains' => [
                'draftkings.com', 'fanduel.com', 'bet365.com', 'betmgm.com',
                'caesars.com', 'pokerstars.com', 'bovada.lv', 'stake.com',
                '888casino.com', 'williamhill.com', 'betway.com',
            ],
        ],
        'Social Networking' => [
            'default_enabled' => 0,
            'domains' => [
                'facebook.com', 'instagram.com', 'tiktok.com', 'x.com',
                'twitter.com', 'snapchat.com', 'reddit.com', 'pinterest.com',
                'threads.net', 'tumblr.com', 'discord.com',
            ],
        ],
        'Video & Entertainment Streaming' => [
            'default_enabled' => 0,
            'domains' => [
                'youtube.com', 'netflix.com', 'twitch.tv', 'hulu.com',
                'disneyplus.com', 'max.com', 'primevideo.com', 'vimeo.com',
                'dailymotion.com', 'rumble.com', 'kick.com',
            ],
        ],
        'Gaming' => [
            'default_enabled' => 0,
            'domains' => [
                'steampowered.com', 'epicgames.com', 'roblox.com', 'minecraft.net',
                'ea.com', 'blizzard.com', 'riotgames.com', 'poki.com',
                'crazygames.com', 'miniclip.com', 'coolmathgames.com',
            ],
        ],
        'Dating' => [
            'default_enabled' => 0,
            'domains' => [
                'tinder.com', 'bumble.com', 'hinge.co', 'match.com',
                'okcupid.com', 'pof.com', 'badoo.com',
            ],
        ],
    ];
}

/**
 * Seeds any missing default URL and Content-Type rules without duplicating existing entries.
 */
function seed_default_filters(PDO $pdo, bool $forceAll = false): array
{
    $addedUrl = 0;
    $addedCt  = 0;

    if ($forceAll || (int)$pdo->query('SELECT COUNT(*) FROM content_rules')->fetchColumn() === 0) {
        $checkCt = $pdo->prepare("SELECT COUNT(*) FROM content_rules WHERE mime_pattern = ? AND device_id = '' AND action = 'block'");
        $insCt   = $pdo->prepare("INSERT INTO content_rules (action, mime_pattern, label, device_id, enabled, notes) VALUES ('block', ?, ?, '', ?, 'Default filter')");
        foreach (default_content_filter_catalog() as $label => $cfg) {
            foreach ($cfg['mimes'] as $mime) {
                $checkCt->execute([$mime]);
                if ((int)$checkCt->fetchColumn() === 0) {
                    $insCt->execute([$mime, $label, (int)$cfg['default_enabled']]);
                    $addedCt++;
                }
            }
        }
    }

    if ($forceAll || (int)$pdo->query('SELECT COUNT(*) FROM url_rules')->fetchColumn() === 0) {
        $checkUrl = $pdo->prepare("SELECT COUNT(*) FROM url_rules WHERE pattern = ? AND match_type = 'domain' AND device_id = '' AND action = 'block'");
        $insUrl   = $pdo->prepare("INSERT INTO url_rules (action, match_type, pattern, category, device_id, skip_content_filter, enabled, notes) VALUES ('block', 'domain', ?, ?, '', 0, ?, 'Default filter')");
        foreach (default_url_filter_catalog() as $category => $cfg) {
            foreach ($cfg['domains'] as $domain) {
                $checkUrl->execute([$domain]);
                if ((int)$checkUrl->fetchColumn() === 0) {
                    $insUrl->execute([$domain, $category, (int)$cfg['default_enabled']]);
                    $addedUrl++;
                }
            }
        }
    }

    return ['url' => $addedUrl, 'content' => $addedCt];
}
