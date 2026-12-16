<?php

namespace App\Http\Controllers;

use App\Models\RefundRequest;
use App\Services\RefundRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefundRequestController extends Controller
{
    public function index(): View
    {
        return view('refund-requests', [
            'requests' => RefundRequest::with('session.warehouse', 'sale.items.variant', 'requester', 'decider')
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->latest('id')
                ->take(100)
                ->get(),
        ]);
    }

    public function approve(Request $request, RefundRequest $refundRequest, RefundRequestService $service): RedirectResponse
    {
        try {
            $return = $service->approve($refundRequest, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        $amount = number_format(-(float) $return->gross_amount, 2, ',', '.');
        $method = $return->payment_method === 'cash' ? 'nakit' : 'karta';

        return back()->with('success', "Onaylandı. İade fişi {$return->number}: müşteriye $amount ₺ $method geri verilecek.");
    }

    public function reject(Request $request, RefundRequest $refundRequest, RefundRequestService $service): RedirectResponse
    {
        try {
            $service->reject($refundRequest, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "İstek {$refundRequest->number} reddedildi, hiçbir kayıt değişmedi.");
    }
}
