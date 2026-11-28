<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\WhatsappDraft;
use Illuminate\Http\Request;
use App\Http\Requests\WhatsappDraftStoreRequest;
use App\Http\Requests\WhatsappDraftUpdateRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WhatsappDraftController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $drafts = WhatsappDraft::with('products')->latest()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($request) {
                $q->where('customer_name', 'like', '%'.$request->string('search').'%')
                    ->orWhere('customer_phone', 'like', '%'.$request->string('search').'%');
            }))
            ->paginate(min($request->integer('per_page', 15) ?: 15, 100));

        return response()->json([
            'data' => $drafts,
            'message' => 'Whatsapp drafts retrieved successfully',
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(WhatsappDraftStoreRequest $request)
    {
        try {
            $draft = DB::transaction(function () use ($request) {
                $data = $request->validated();
                $items = $data['whatsapp_draft_items'];
                unset($data['whatsapp_draft_items']);

                $draft = WhatsappDraft::create($data);
                $draft->syncItems($items);

                return $draft->refresh()->load('products');
            });

            return response()->json([
                'data' => $draft,
                'message' => 'Whatsapp draft created successfully',
            ], 201);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to create whatsapp draft.',
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(WhatsappDraft $whatsappDraft)
    {
        return response()->json([
            'data' => $whatsappDraft->load('products'),
            'message' => 'Whatsapp draft retrieved successfully',
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(WhatsappDraft $whatsappDraft)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(WhatsappDraftUpdateRequest $request, WhatsappDraft $whatsappDraft)
    {
        try {
            [$updatedDraft, $orderId] = DB::transaction(function () use ($request, $whatsappDraft) {
                $data = $request->validated();
                $items = $data['whatsapp_draft_items'];
                unset($data['whatsapp_draft_items']);

                $whatsappDraft->update($data);
                $accepted = $whatsappDraft->wasChanged('status')
                    && $whatsappDraft->status === 'accepted';

                $whatsappDraft->syncItems($items);

                $orderId = null;
                if ($accepted) {
                    $orderId = $this->convertToOrder($whatsappDraft)->id;
                }

                return [$whatsappDraft->refresh()->load('products'), $orderId];
            });

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to update whatsapp draft.',
            ], 500);
        }

        return response()->json([
            'data' => $updatedDraft,
            'order_id' => $orderId,
            'message' => 'Whatsapp draft updated successfully',
        ], 200);
    }

    private function convertToOrder(WhatsappDraft $draft): Order
    {
        $items = DB::table('whatsapp_draft_items')
            ->where('whatsapp_draft_id', $draft->id)
            ->get()
            ->map(fn ($item) => [
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
            ])
            ->all();

        $order = Order::create([
            'customer_name' => $draft->customer_name,
            'customer_phone' => $draft->customer_phone,
            'notes' => $draft->notes,
            'pickup_date' => $draft->date,
            'status' => 'on_progress',
        ]);

        $order->syncItems($items);

        return $order;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(WhatsappDraft $whatsappDraft)
    {
        try {
            DB::transaction(function () use ($whatsappDraft) {
                $whatsappDraft->delete();
            });

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to delete whatsapp draft.',
            ], 500);
        }

        return response()->json([
            'message' => 'Whatsapp draft deleted successfully',
        ], 200);
    }
}
