<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PenjualanController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\ProfileController;
use App\Services\MidtransPembeliService;
use App\Http\Controllers\Pembeli\CheckoutController;


Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware('auth')
    ->name('dashboard');

Route::middleware(['auth', 'role:pembeli'])
    ->prefix('pembeli')
    ->name('pembeli.')
    ->group(function () {
        // Membuat pesanan dan pembayaran
        Route::post('/checkout', [CheckoutController::class, 'store'])
            ->name('checkout.store');

        // Memverifikasi pembayaran
        Route::post('/pesanan/{pesanan}/verifikasi', [
            CheckoutController::class,
            'verifikasi'
        ])->name('pesanan.verifikasi');
    });

Route::get('/test-midtrans-romi', function (
    MidtransPembeliService $midtrans
) {
    try {
        return response()->json([
            'message' => 'Konfigurasi Midtrans Romi berhasil dimuat.',
            'mode' => config('midtrans_pembeli.is_production')
                ? 'Production'
                : 'Sandbox',
        ]);
    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'message' => 'Terjadi kesalahan konfigurasi Midtrans.',
        ], 500);
    }
});

// Chatbot
Route::middleware('chatbot.akses')->group(function () {
    Route::get('/chatbot', [ChatbotController::class, 'index'])
        ->name('chatbot.index');

    Route::post('/chatbot/pesan', [ChatbotController::class, 'pesan'])
        ->name('chatbot.pesan');
});

Route::middleware('auth')->group(function () {

    // Produk
    Route::get('/produk', [ProdukController::class, 'index'])
        ->name('produk.index');

    // Penjualan
    Route::get('/penjualan', [PenjualanController::class, 'index'])
        ->name('penjualan.index');

    Route::post('/penjualan', [PenjualanController::class, 'store'])
        ->name('penjualan.store');


    Route::middleware('role:pemilik')->group(function () {
        Route::get('/chatbot/log', [ChatbotController::class, 'log'])
            ->name('chatbot.log');

        Route::get('/produk/create', [ProdukController::class, 'create'])
            ->name('produk.create');

        Route::post('/produk', [ProdukController::class, 'store'])
            ->name('produk.store');

        Route::get('/produk/{produk}/edit', [ProdukController::class, 'edit'])
            ->name('produk.edit');

        Route::put('/produk/{produk}', [ProdukController::class, 'update'])
            ->name('produk.update');

        Route::delete('/produk/{produk}', [ProdukController::class, 'destroy'])
            ->name('produk.destroy');
    });

    // Profil
    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');
});

require __DIR__.'/auth.php';
