<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MidtransPembeliService
{
    public const STATUS_LUNAS = ['settlement', 'capture'];

    public const STATUS_GAGAL = ['expire', 'cancel', 'deny', 'failure'];

    private function baseUrl(): string
    {
        return config('midtrans_pembeli.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    private function http(): PendingRequest
    {
        $kunci = config('midtrans_pembeli.server_key');

        if (! $kunci) {
            throw new RuntimeException(
                'MIDTRANS_PEMBELI_SERVER_KEY belum diisi di file .env.'
            );
        }

        return Http::withBasicAuth($kunci, '')
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }

    /**
     * Membuat transaksi QR GoPay.
     *
     * @return array{transaction_id: ?string, status: string, qr_url: ?string}
     */
    public function buatQr(string $orderId, int $jumlah): array
    {
        $respons = $this->http()->post($this->baseUrl().'/v2/charge', [
            'payment_type' => 'gopay',
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $jumlah,
            ],
        ]);

        $data = $this->pastikanBerhasil(
            $respons->json() ?? [],
            'membuat QR pembayaran'
        );

        $qr = collect($data['actions'] ?? [])
            ->firstWhere('name', 'generate-qr-code');

        return [
            'transaction_id' => $data['transaction_id'] ?? null,
            'status' => $data['transaction_status'] ?? 'pending',
            'qr_url' => $qr['url'] ?? null,
        ];
    }

    /**
     * Memeriksa status pembayaran.
     *
     * @return array{status: string, jumlah: ?int}
     */
    public function status(string $orderId): array
    {
        $respons = $this->http()->get(
            $this->baseUrl().'/v2/'.rawurlencode($orderId).'/status'
        );

        $data = $respons->json() ?? [];

        // Midtrans membalas kode 407 untuk transaksi kedaluwarsa.
        // Itu status akhir yang valid, bukan kegagalan pemeriksaan.
        if ((string) ($data['status_code'] ?? '') === '407') {
            $data['transaction_status'] = 'expire';
        } else {
            $data = $this->pastikanBerhasil($data, 'memeriksa status pembayaran');
        }

        return [
            'status' => $data['transaction_status'] ?? 'pending',
            'jumlah' => isset($data['gross_amount'])
                ? (int) round((float) $data['gross_amount'])
                : null,
        ];
    }

    public static function lunas(string $status): bool
    {
        return in_array($status, self::STATUS_LUNAS, true);
    }

    public static function gagal(string $status): bool
    {
        return in_array($status, self::STATUS_GAGAL, true);
    }

    private function pastikanBerhasil(array $data, string $aksi): array
    {
        $kode = (string) ($data['status_code'] ?? '');

        if (! in_array($kode, ['200', '201'], true)) {
            $pesan = $data['status_message']
                ?? 'tidak ada respons dari Midtrans';

            throw new RuntimeException(
                'Gagal '.$aksi.': '.$pesan.' (kode '.($kode ?: '-').')'
            );
        }

        return $data;
    }
}
