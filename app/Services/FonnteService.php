<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FonnteService
{
    protected string $token;

    public function __construct()
    {
        $this->token = config('services.fonnte.token', '');
    }

    /**
     * Kirim pesan WhatsApp menggunakan Fonnte
     *
     * @param string $target Nomor HP tujuan (contoh: 08123456789)
     * @param string $message Isi pesan WhatsApp
     * @return bool True jika berhasil, False jika gagal
     */
    public function sendMessage(string $target, string $message): bool
    {
        if (empty($this->token)) {
            Log::warning('Fonnte token is empty. Cannot send WhatsApp message.');
            return false;
        }

        try {
            // Normalisasi nomor: Fonnte butuh format tanpa + dan tanpa leading 0
            // Contoh: +6287826769889 → 6287826769889
            //         087826769889  → 87826769889  (dengan countryCode=62 → 6287826769889)
            $normalizedTarget = $target;

            if (str_starts_with($normalizedTarget, '+')) {
                // +6287... → 6287...  (sudah ada kode negara, hapus + saja)
                $normalizedTarget = ltrim($normalizedTarget, '+');
                $payload = [
                    'target'  => $normalizedTarget,
                    'message' => $message,
                ];
            } elseif (str_starts_with($normalizedTarget, '62')) {
                // 6287... → langsung kirim tanpa countryCode
                $payload = [
                    'target'  => $normalizedTarget,
                    'message' => $message,
                ];
            } else {
                // 087... atau 87... → pakai countryCode
                $normalizedTarget = ltrim($normalizedTarget, '0'); // hapus leading 0 jika ada
                $payload = [
                    'target'      => $normalizedTarget,
                    'message'     => $message,
                    'countryCode' => '62',
                ];
            }

            $response = Http::withHeaders([
                'Authorization' => $this->token
            ])->post('https://api.fonnte.com/send', $payload);

            $result = $response->json();

            if ($response->successful() && isset($result['status']) && $result['status'] === true) {
                return true;
            }

            Log::error('Fonnte send message failed', ['response' => $result]);
            return false;
        } catch (\Exception $e) {
            Log::error('Fonnte API error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kirim notifikasi WhatsApp ke admin ketika ada order baru masuk
     * atau ketika pembayaran Doku berhasil (status lunas).
     *
     * @param Order $order     Order yang ingin diberitahukan
     * @param bool  $isPaid    True jika dipanggil setelah pembayaran lunas (Doku callback)
     */
    public function sendAdminOrderNotification(Order $order, bool $isPaid = false): bool
    {
        $adminPhone = config('services.fonnte.admin_phone', '');

        if (empty($adminPhone)) {
            Log::warning('Fonnte: ADMIN_PHONE_NUMBER tidak diset. Notifikasi admin WA dilewati.');
            return false;
        }

        $customerName  = $order->shippingAddresses->first_name ?? 'Pelanggan';
        $customerEmail = $order->users?->email ?? 'Guest';
        $totalPrice    = 'Rp ' . number_format($order->total_price, 0, ',', '.');
        $shippingType  = $order->shippingMethods?->name ?? '-';
        $orderTime     = $order->created_at?->format('d M Y, H:i') ?? now()->format('d M Y, H:i');

        if ($isPaid) {
            $message = "✅ *PEMBAYARAN DITERIMA!*\n\n"
                     . "📦 *ID Order:* #" . $order->id . "\n"
                     . "👤 *Pelanggan:* " . $customerName . "\n"
                     . "📧 *Email:* " . $customerEmail . "\n"
                     . "💰 *Total:* " . $totalPrice . "\n"
                     . "🚚 *Pengiriman:* " . $shippingType . "\n"
                     . "💳 *Status Bayar:* LUNAS (via Doku)\n"
                     . "⏰ *Waktu Order:* " . $orderTime . "\n\n"
                     . "Silakan cek dashboard admin untuk memproses pesanan ini.";
        } else {
            $message = "🛍️ *ORDER BARU MASUK!*\n\n"
                     . "📦 *ID Order:* #" . $order->id . "\n"
                     . "👤 *Pelanggan:* " . $customerName . "\n"
                     . "📧 *Email:* " . $customerEmail . "\n"
                     . "💰 *Total:* " . $totalPrice . "\n"
                     . "🚚 *Pengiriman:* " . $shippingType . "\n"
                     . "⏰ *Waktu:* " . $orderTime . "\n\n"
                     . "Silakan cek dashboard admin untuk detail lengkapnya.";
        }

        return $this->sendMessage($adminPhone, $message);
    }
}
