<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MidtransService
{
    /** Status yang berarti uang sudah masuk. */
    public const STATUS_LUNAS = ['settlement', 'capture'];

    /** Status akhir yang berarti pembayaran tidak akan terjadi. */
    public const STATUS_GAGAL = ['expire', 'cancel', 'deny', 'failure'];

    private function baseUrl(): string
    {
        return config('midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    private function http(): PendingRequest
    {
        $kunci = config('midtrans.server_key');

        if (! $kunci) {
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum diisi di file .env.');
        }

        // Autentikasi Midtrans: server key sebagai username, password kosong.
        return Http::withBasicAuth($kunci, '')->acceptJson()->asJson()->timeout(15);
    }

    /**
     * Buat transaksi QR (GoPay/QRIS).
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

        $data = $this->pastikanBerhasil($respons->json() ?? [], 'membuat QR pembayaran');

        $qr = collect($data['actions'] ?? [])->firstWhere('name', 'generate-qr-code');

        return [
            'transaction_id' => $data['transaction_id'] ?? null,
            'status' => $data['transaction_status'] ?? 'pending',
            'qr_url' => $qr['url'] ?? null,
        ];
    }

    /**
     * Tanyakan status terbaru ke Midtrans.
     *
     * @return array{status: string, jumlah: ?int}
     */
    public function status(string $orderId): array
    {
        $respons = $this->http()->get($this->baseUrl().'/v2/'.rawurlencode($orderId).'/status');

        $data = $this->pastikanBerhasil($respons->json() ?? [], 'memeriksa status pembayaran');

        return [
            'status' => $data['transaction_status'] ?? 'pending',
            'jumlah' => isset($data['gross_amount']) ? (int) round((float) $data['gross_amount']) : null,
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

    /** Midtrans menaruh hasilnya di status_code dalam isi respons, bukan hanya di kode HTTP. */
    private function pastikanBerhasil(array $data, string $aksi): array
    {
        $kode = (string) ($data['status_code'] ?? '');

        if (! in_array($kode, ['200', '201'], true)) {
            $pesan = $data['status_message'] ?? 'tidak ada respons dari Midtrans';

            throw new RuntimeException('Gagal '.$aksi.': '.$pesan.' (kode '.($kode ?: '-').')');
        }

        return $data;
    }
}