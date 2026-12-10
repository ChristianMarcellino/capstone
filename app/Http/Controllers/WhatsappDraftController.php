<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\WhatsappDraft;
use Illuminate\Http\Request;
use App\Http\Requests\WhatsappDraftStoreRequest;
use App\Http\Requests\WhatsappDraftUpdateRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class WhatsappDraftController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = addcslashes((string) $request->input('search', ''), '\\%_');

        $drafts = WhatsappDraft::with('products')->latest()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', '%'.$search.'%')
                    ->orWhere('customer_phone', 'like', '%'.$search.'%');
            }))
            ->paginate(max(1, min($request->integer('per_page', 15) ?: 15, 100)));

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
            [$draft, $created] = DB::transaction(function () use ($request) {
                $data = $request->validated();
                $items = $data['whatsapp_draft_items'];
                unset($data['whatsapp_draft_items']);

                // drafts are always born pending — status changes happen via update (admin)
                $data['status'] = 'pending';

                if (!empty($data['client_token'])) {
                    $existing = WhatsappDraft::where('client_token', $data['client_token'])->first();
                    if ($existing) {
                        return [$existing->load('products'), false];
                    }
                }

                $draft = WhatsappDraft::create($data);
                $draft->assertStockAvailable($items);
                $draft->syncItems($items);

                return [$draft->refresh()->load('products'), true];
            });

            return response()->json([
                'data' => $draft,
                'message' => $created
                    ? 'Whatsapp draft created successfully'
                    : 'Whatsapp draft already exists',
            ], $created ? 201 : 200);

        } catch (QueryException $e) {
            // unique index backstop: concurrent request with same client_token won the race
            $token = $request->input('client_token');
            if (($e->errorInfo[1] ?? null) === 1062 && $token) {
                $existing = WhatsappDraft::where('client_token', $token)->first();
                if ($existing) {
                    return response()->json([
                        'data' => $existing->load('products'),
                        'message' => 'Whatsapp draft already exists',
                    ], 200);
                }
            }

            report($e);

            return response()->json([
                'message' => 'Failed to create whatsapp draft.',
            ], 500);
        } catch (ValidationException $e) {
            throw $e;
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
                // lock the row: concurrent accepts queue here, then see fresh status
                $draft = WhatsappDraft::whereKey($whatsappDraft->id)->lockForUpdate()->firstOrFail();

                $data = $request->validated();
                $items = $data['whatsapp_draft_items'];
                unset($data['whatsapp_draft_items']);

                $draft->update($data);
                $accepted = $draft->wasChanged('status')
                    && $draft->status === 'accepted';

                $draft->syncItems($items);

                $orderId = null;
                if ($accepted) {
                    // draft may have been accepted -> reverted -> accepted again:
                    // reuse the existing order instead of duplicating (tracking_token is unique)
                    $orderId = $draft->order?->id ?? $this->convertToOrder($draft)->id;
                }

                return [$draft->refresh()->load('products'), $orderId];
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
                // carry the draft-time snapshot so order total matches what guest saw
                'item_price' => $item->item_price,
                'item_name' => $item->item_name,
            ])
            ->all();

        $order = Order::create([
            'customer_name' => $draft->customer_name,
            'customer_phone' => $draft->customer_phone,
            'notes' => $draft->notes,
            'pickup_date' => $draft->date,
            'status' => 'on_progress',
            'whatsapp_draft_id' => $draft->id,
            'tracking_token' => $draft->tracking_token,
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
