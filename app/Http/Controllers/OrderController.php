<?php

namespace App\Http\Controllers;

use App\Models\Order;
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
        $orders = Order::with('products')->latest()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($request) {
                $q->where('customer_name', 'like', '%'.$request->string('search').'%')
                    ->orWhere('customer_phone', 'like', '%'.$request->string('search').'%');
            }))
            ->paginate(min($request->integer('per_page', 15) ?: 15, 100));

        return response()->json([
            'data' => $orders,
            'message' => 'Orders retrieved successfully',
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
                $data = $request->validated();
                $items = $data['order_items'];
                unset($data['order_items']);

                $order->update($data);
                $order->syncItems($items);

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
