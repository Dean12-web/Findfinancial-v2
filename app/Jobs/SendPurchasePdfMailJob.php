<?php

namespace App\Jobs;

use App\Models\Transaction\ViewStoreOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;

class SendPurchasePdfMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly string $orderId,
        public readonly string $email,
        public readonly int $projectId
    ) {}

    public function handle(): void
    {
        $order = ViewStoreOrder::query()
            ->where('project_id', $this->projectId)
            ->where('role_project', 'buyer')
            ->where('order_id', $this->orderId)
            ->with(['details.product', 'supplier', 'store'])
            ->first();

        if (!$order) {
            return;
        }

        $html = $this->buildEmailHtml($order);
        $subject = "Faktur Pembelian #{$this->orderId}";

        $pdfData = $this->renderPdfIfAvailable($order);
        $safeOrderId = str_replace(['/', '\\'], '-', $this->orderId);

        Mail::html($html, function (Message $message) use ($subject, $pdfData, $safeOrderId) {
            $message->to($this->email)->subject($subject);

            if ($pdfData !== null) {
                $message->attachData($pdfData, "Purchase-{$safeOrderId}.pdf", [
                    'mime' => 'application/pdf',
                ]);
            }
        });
    }

    private function renderPdfIfAvailable(ViewStoreOrder $order): ?string
    {
        $pdfFacade = 'Barryvdh\\DomPDF\\Facade\\Pdf';

        if (!class_exists($pdfFacade) || !View::exists('pdf.purchase-invoice')) {
            return null;
        }

        return $pdfFacade::loadView('pdf.purchase-invoice', ['order' => $order])->output();
    }

    private function buildEmailHtml(ViewStoreOrder $order): string
    {
        $supplierName = e($order->supplier?->name ?? 'Supplier');
        $orderNo = e($order->order_id);
        $totalAmount = 'Rp' . number_format((int) $order->total_amount, 0, ',', '.');
        $dueDate = e($order->billing_due_date?->format('Y-m-d') ?? '-');

        return <<<HTML
        <div style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.6;">
            <h2 style="margin-bottom: 8px;">Faktur Pembelian #{$orderNo}</h2>
            <p>Yth. {$supplierName},</p>
            <p>Berikut rincian faktur pembelian dari FindFinancial:</p>
            <ul>
                <li><strong>No. Transaksi:</strong> {$orderNo}</li>
                <li><strong>Total Tagihan:</strong> {$totalAmount}</li>
                <li><strong>Jatuh Tempo:</strong> {$dueDate}</li>
            </ul>
            <p>Terima kasih.</p>
        </div>
        HTML;
    }
}
