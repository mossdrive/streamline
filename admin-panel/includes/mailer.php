<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Send notification email via PHP mail() or direct SMTP (no external Composer deps needed).
 */
function send_admin_email(string $to, string $subject, string $bodyText): array
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Admin email address is not configured or invalid.'];
    }

    $from = trim(get_setting('mail_from', 'noreply@streamline-filter.local'));
    if ($from === '') {
        $from = 'noreply@streamline-filter.local';
    }

    if (get_setting('smtp_enabled', '0') === '1' && trim(get_setting('smtp_host', '')) !== '') {
        return send_via_smtp($to, $from, $subject, $bodyText);
    }

    $headers = [
        'From: Streamline Filter <' . $from . '>',
        'Reply-To: ' . $from,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: StreamlineFilter/1.0',
    ];
    $ok = @mail($to, $subject, $bodyText, implode("\r\n", $headers));
    return ['ok' => (bool)$ok, 'error' => $ok ? '' : 'PHP mail() returned false'];
}

function send_via_smtp(string $to, string $from, string $subject, string $bodyText): array
{
    $host = trim(get_setting('smtp_host', ''));
    $port = (int)get_setting('smtp_port', '587');
    $user = trim(get_setting('smtp_user', ''));
    $pass = get_setting('smtp_pass', '');
    $enc  = strtolower(trim(get_setting('smtp_encryption', 'tls')));

    $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 10);
    if (!$fp) {
        return ['ok' => false, 'error' => "SMTP connect failed: $errstr ($errno)"];
    }
    stream_set_timeout($fp, 10);

    $read = function () use ($fp): string {
        $resp = '';
        while (($line = fgets($fp, 515)) !== false) {
            $resp .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        return $resp;
    };

    $cmd = function (string $c, array $expectCodes) use ($fp, $read): array {
        fwrite($fp, $c . "\r\n");
        $resp = $read();
        $code = (int)substr($resp, 0, 3);
        return ['ok' => in_array($code, $expectCodes, true), 'resp' => trim($resp)];
    };

    $greet = $read();
    if ((int)substr($greet, 0, 3) !== 220) {
        fclose($fp);
        return ['ok' => false, 'error' => 'SMTP greeting error: ' . trim($greet)];
    }

    $ehloHost = gethostname() ?: 'localhost';
    $r = $cmd("EHLO $ehloHost", [250]);
    if (!$r['ok']) {
        fclose($fp);
        return ['ok' => false, 'error' => 'EHLO failed: ' . $r['resp']];
    }

    if ($enc === 'tls') {
        $r = $cmd('STARTTLS', [220]);
        if (!$r['ok']) {
            fclose($fp);
            return ['ok' => false, 'error' => 'STARTTLS failed: ' . $r['resp']];
        }
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp);
            return ['ok' => false, 'error' => 'TLS negotiation failed'];
        }
        $cmd("EHLO $ehloHost", [250]);
    }

    if ($user !== '') {
        $r = $cmd('AUTH LOGIN', [334]);
        if (!$r['ok']) { fclose($fp); return ['ok' => false, 'error' => 'AUTH LOGIN failed: ' . $r['resp']]; }
        $r = $cmd(base64_encode($user), [334]);
        if (!$r['ok']) { fclose($fp); return ['ok' => false, 'error' => 'SMTP username rejected: ' . $r['resp']]; }
        $r = $cmd(base64_encode($pass), [235]);
        if (!$r['ok']) { fclose($fp); return ['ok' => false, 'error' => 'SMTP password rejected: ' . $r['resp']]; }
    }

    $r = $cmd("MAIL FROM:<$from>", [250]);
    if (!$r['ok']) { fclose($fp); return ['ok' => false, 'error' => 'MAIL FROM failed: ' . $r['resp']]; }

    $r = $cmd("RCPT TO:<$to>", [250, 251]);
    if (!$r['ok']) { fclose($fp); return ['ok' => false, 'error' => 'RCPT TO failed: ' . $r['resp']]; }

    $r = $cmd('DATA', [354]);
    if (!$r['ok']) { fclose($fp); return ['ok' => false, 'error' => 'DATA failed: ' . $r['resp']]; }

    $safeSubject = str_replace(["\r", "\n"], '', $subject);
    $msg = "From: Streamline Filter <$from>\r\n"
         . "To: <$to>\r\n"
         . "Subject: $safeSubject\r\n"
         . "Date: " . date('r') . "\r\n"
         . "MIME-Version: 1.0\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\n"
         . "\r\n"
         . str_replace("\n.", "\n..", str_replace(["\r\n", "\r"], "\n", $bodyText))
         . "\r\n.";

    $r = $cmd($msg, [250]);
    $cmd('QUIT', [221]);
    fclose($fp);

    return ['ok' => $r['ok'], 'error' => $r['ok'] ? '' : 'SMTP send failed: ' . $r['resp']];
}
