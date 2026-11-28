<?php

namespace Tests\Feature;

use App\Services\MidtransService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class MidtransServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'midtrans.server_key' => 'SB-Mid-server-contoh',
            'midtrans.is_production' => false,
        ]);
    }

    public function test_buat_qr_mengirim_data_dengan_autentikasi_dan_mengembalikan_alamat_qr(): void
    {
        Http::fake([
            'api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'status_message' => 'GO-PAY transaction is created',
                'transaction_id' => 'abc-123',
                'transaction_status' => 'pending',
                'actions' => [
                    ['name' => 'generate-qr-code', 'method' => 'GET', 'url' => 'https://contoh.test/qr.png'],
                    ['name' => 'get-status', 'method' => 'GET', 'url' => 'https://contoh.test/status'],
                ],
            ], 201),
        ]);

        $hasil = app(MidtransService::class)->buatQr('TRX-20261128-ABC123', 9700);

        $this->assertSame('abc-123', $hasil['transaction_id']);
        $this->assertSame('pending', $hasil['status']);
        $this->assertSame('https://contoh.test/qr.png', $hasil['qr_url']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.sandbox.midtrans.com/v2/charge'
                && $request->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-contoh:'))
                && $request['payment_type'] === 'gopay'
                && $request['transaction_details']['order_id'] === 'TRX-20261128-ABC123'
                && $request['transaction_details']['gross_amount'] === 9700;
        });
    }

    public function test_status_dibaca_dari_midtrans(): void
    {
        Http::fake([
            'api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'status_code' => '200',
                'transaction_status' => 'settlement',
                'gross_amount' => '9700.00',
            ], 200),
        ]);

        $hasil = app(MidtransService::class)->status('TRX-20261128-ABC123');

        $this->assertSame('settlement', $hasil['status']);
        $this->assertSame(9700, $hasil['jumlah']);
        $this->assertTrue(MidtransService::lunas($hasil['status']));
    }

    public function test_balasan_error_dari_midtrans_menjadi_pengecualian(): void
    {
        Http::fake([
            'api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '401',
                'status_message' => 'Access denied due to unauthorized transaction',
            ], 401),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Access denied');

        app(MidtransService::class)->buatQr('TRX-1', 1000);
    }

    public function test_tanpa_server_key_melempar_pengecualian_yang_jelas(): void
    {
        config(['midtrans.server_key' => null]);
        Http::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('MIDTRANS_SERVER_KEY');

        app(MidtransService::class)->status('TRX-1');
    }

    public function test_pengelompokan_status(): void
    {
        $this->assertTrue(MidtransService::lunas('settlement'));
        $this->assertFalse(MidtransService::lunas('pending'));
        $this->assertTrue(MidtransService::gagal('expire'));
        $this->assertTrue(MidtransService::gagal('deny'));
        $this->assertFalse(MidtransService::gagal('pending'));
    }
}