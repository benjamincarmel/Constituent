<?php
/**
 * Notifier — email, Slack, Discord and generic webhooks.
 *
 *   Notifier::mail($to, $subject, $body)          plain-text email via PHP mail()
 *   Notifier::alert($business, $survey, $resp)    "save the customer" alert on low scores
 *   Notifier::webhook($business, $event, $data)   signed JSON POST to the business's endpoint
 *
 * Outbound HTTP uses cURL with short timeouts so a slow endpoint never
 * delays the customer's form submission noticeably.
 * EXTEND: add another alert channel by adding a method and calling it in alert().
 */
namespace App;

class Notifier
{
    public static function mail(string $to, string $subject, string $body, ?string $replyTo = null): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
        $appName = (string)setting('app_name', 'Constituent');
        $from = setting('mail_from') ?: ('no-reply@' . (parse_url(base_url(), PHP_URL_HOST) ?: 'localhost'));
        $headers = [
            'From: ' . self::header($appName) . ' <' . $from . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ];
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers[] = 'Reply-To: ' . $replyTo;
        $subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        return @mail($to, $subject, $body, implode("\r\n", $headers));
    }

    private static function header(string $s): string
    {
        return '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $s)) . '?=';
    }

    /** True when this response should trigger a low-score alert. */
    public static function isAlertWorthy(array $business, array $response): bool
    {
        if (empty($business['alerts_enabled'])) return false;
        if ($response['nps'] !== null && (int)$response['nps'] <= (int)$business['alert_threshold']) return true;
        if ($response['rating'] !== null && (float)$response['rating'] <= (float)$business['alert_rating']) return true;
        return ($response['sentiment_label'] ?? '') === 'negative';
    }

    public static function alert(array $business, array $survey, array $response, array $answers): void
    {
        $link = url('app/inbox/' . $response['id']);
        $score = [];
        if ($response['nps'] !== null) $score[] = 'NPS ' . $response['nps'] . '/10';
        if ($response['rating'] !== null) $score[] = number_format((float)$response['rating'], 1) . '/5';
        $who = $response['name'] ?: ($response['email'] ?: 'A customer');
        $comment = $response['quote'] ? '“' . str_limit($response['quote'], 280) . '”' : '(no comment)';
        $follow = $response['consent_contact'] ? "\n⚑ They asked for someone to reach out." : '';
        $title = "⚠ Low score on “{$survey['title']}”: " . implode(' · ', $score);
        $text = "$title\n$who said: $comment$follow\nRespond within 24h to save the relationship → $link";

        $to = $business['alert_email'] ?: DB::value("SELECT email FROM {users} WHERE business_id = ? AND role = 'owner' ORDER BY id LIMIT 1", [$business['id']]);
        if ($to) {
            self::mail($to, $title, $text . "\n\n— " . setting('app_name', 'Constituent'), $response['email'] ?: null);
        }
        if ($u = safe_url($business['slack_webhook'] ?? null)) {
            self::post($u, ['text' => $text]);
        }
        if ($u = safe_url($business['discord_webhook'] ?? null)) {
            self::post($u, ['content' => mb_substr($text, 0, 1900)]);
        }
    }

    /** Signed webhook: header X-Constituent-Signature = sha256 HMAC of the body with the business secret. */
    public static function webhook(array $business, string $event, array $data): void
    {
        $url = safe_url($business['webhook_url'] ?? null);
        if (!$url) return;
        $body = json_encode(['event' => $event, 'sent_at' => gmdate('c'), 'data' => $data], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $sig = hash_hmac('sha256', $body, (string)($business['webhook_secret'] ?? ''));
        self::post($url, null, $body, ['X-Constituent-Event: ' . $event, 'X-Constituent-Signature: sha256=' . $sig]);
    }

    /** Fire-and-forget JSON POST. */
    public static function post(string $url, ?array $json, ?string $raw = null, array $headers = []): bool
    {
        if (!function_exists('curl_init')) return false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $raw ?? json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'User-Agent: Constituent/' . CN_VERSION], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);
        curl_exec($ch);
        $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) < 400;
        curl_close($ch);
        return $ok;
    }

    /** Verify a Cloudflare Turnstile token when the admin has configured keys. */
    public static function turnstileOk(?string $token): bool
    {
        $secret = (string)setting('turnstile_secret', '');
        if ($secret === '') return true; // not enabled
        if (!$token || !function_exists('curl_init')) return false;
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['secret' => $secret, 'response' => $token, 'remoteip' => client_ip()]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
        ]);
        $res = json_decode((string)curl_exec($ch), true);
        curl_close($ch);
        return !empty($res['success']);
    }
}
