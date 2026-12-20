<?php
declare(strict_types=1);

class AiGagal extends Exception
{
}

/**
 * Panggil OmniRoute (format OpenAI chat/completions). API key hanya ada di sini,
 * di sisi server; tidak pernah dikirim ke browser dan tidak ditulis ke log.
 */
function panggil_ai(string $system, string $user): string
{
    $c = cfg()['ai'];
    if ($c['key'] === '' || $c['model'] === '') {
        throw new AiGagal('API key atau nama model AI belum diisi di config.local.php');
    }

    $payload = json_encode([
        'model'       => $c['model'],
        'temperature' => 0.2,
        'max_tokens'  => 700,
        'messages'    => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($c['url']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => (int) $c['timeout'],
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $c['key'],
        ],
    ]);
    $res = curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($res === false) {
        throw new AiGagal('Koneksi ke AI gagal atau terlalu lambat: ' . $err);
    }
    if ($kode !== 200) {
        throw new AiGagal("AI membalas HTTP $kode");
    }
    $data = json_decode((string) $res, true);
    $isi = $data['choices'][0]['message']['content'] ?? null;
    if (!is_string($isi) || trim($isi) === '') {
        throw new AiGagal('Balasan AI kosong atau formatnya tidak dikenali');
    }
    return $isi;
}
