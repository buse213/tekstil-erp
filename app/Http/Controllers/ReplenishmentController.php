<?php

namespace App\Http\Controllers;

use App\Services\ReplenishmentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReplenishmentController extends Controller
{
    public function index(ReplenishmentService $service): View
    {
        return view('replenishment', ['rows' => $service->suggestions()]);
    }

    public function store(ReplenishmentService $service): RedirectResponse
    {
        try {
            $transfers = $service->createTransfers();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('transfers.index')
            ->with('success', 'Yola çıkan transferler: ' . $transfers->pluck('number')->join(', ') . '.');
    }
}
