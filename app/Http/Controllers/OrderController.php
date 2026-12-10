<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\WhatsappDraft;
use Illuminate\Http\Request;
use App\Http\Requests\OrderStoreRequest;
use App\Http\Requests\OrderUpdateRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = addcslashes((string) $request->input('search', ''), '\\%_');

        $orders = Order::with('products')->latest()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', '%'.$search.'%')
                    ->orWhere('customer_phone', 'like', '%'.$search.'%');
            }))
            ->paginate(max(1, min($request->integer('per_page', 15) ?: 15, 100)));

        return response()->json([
            'data' => $orders,
            'message' => 'Orders retrieved successfully',
        ]);
    }

    /**
     * Public order tracking by unique token.
     */
    public function track(string $token)
    {
        $mapProducts = fn ($model) => $model->load('products')->products->map(fn ($p) => [
            'name' => $p->name,
            'quantity' => $p->pivot->quantity,
            'item_price' => $p->pivot->item_price,
        ])->values();

        $order = Order::where('tracking_token', $token)->first();

        if ($order) {
            return response()->json([
                'data' => [
                    'stage' => 'order',
                    'status' => $order->status,
                    'pickup_date' => $order->pickup_date,
                    'total' => $order->total,
                    'customer_name' => $order->customer_name,
                    'products' => $mapProducts($order),
                ],
                'message' => 'Order retrieved successfully',
            ]);
        }

        // not an order yet — may be a pending/rejected/expired draft
        $draft = WhatsappDraft::where('tracking_token', $token)->firstOrFail();

        return response()->json([
            'data' => [
                'stage' => 'draft',
                'status' => $draft->status,
                'pickup_date' => $draft->date,
                'total' => $draft->total,
                'customer_name' => $draft->customer_name,
                'products' => $mapProducts($draft),
            ],
            'message' => 'Order retrieved successfully',
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(OrderStoreRequest $request)
    {
        try {
            $order = DB::transaction(function () use ($request) {
                $data = $request->validated();
                $items = $data['order_items'];
                unset($data['order_items']);

                $order = Order::create($data);
                $order->syncItems($items);

                return $order->refresh()->load('products');
            });

            return response()->json([
                'data' => $order,
                'message' => 'Order created successfully',
            ], 201);

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to create order.',
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Order $order)
    {
        return response()->json([
            'data' => $order->load('products'),
            'message' => 'Order retrieved successfully',
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Order $order)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(OrderUpdateRequest $request, Order $order)
    {
        try {
            $updatedOrder = DB::transaction(function () use ($request, $order) {
                // re-fetch under lock — two concurrent updates must not both
                // see the same old status and double-restore/double-deduct stock
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $oldStatus = $order->status;

                $data = $request->validated();
                $items = $data['order_items'];
                unset($data['order_items']);
                $newStatus = $data['status'];

                // -> cancelled: release stock held by current items, whatever the
                // previous status. cancelled always means "no stock held", so
                // reactivating later deducts exactly once — no drift on
                // complete -> cancelled -> on_progress.
                if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
                    $order->restoreItemsStock();
                }

                // cancelled -> active: pivot rows hold no stock anymore, clear them so
                // syncItems doesn't "restore" them a second time before re-deducting.
                // Keep their price/name snapshot so reactivation doesn't re-price.
                $preserved = null;
                if ($oldStatus === 'cancelled' && $newStatus !== 'cancelled') {
                    $preserved = DB::table('order_items')->where('order_id', $order->id)->get()->keyBy('product_id');
                    DB::table('order_items')->where('order_id', $order->id)->delete();
                }

                $order->update($data);
                $order->syncItems($items, $preserved);

                return $order->refresh()->load('products');
            });

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to update order.',
            ], 500);
        }

        return response()->json([
            'data' => $updatedOrder,
            'message' => 'Order updated successfully',
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Order $order)
    {
        try {
            DB::transaction(function () use ($order) {
                $order->delete();
            });

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to delete order.',
            ], 500);
        }

        return response()->json([
            'message' => 'Order deleted successfully',
        ], 200);
    }
}
