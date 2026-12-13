<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use App\Http\Requests\ProductStoreRequest;
use App\Http\Requests\ProductUpdateRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $isAdmin = auth('sanctum')->user()?->role === 'admin';
        $search = addcslashes((string) $request->input('search', ''), '\\%_');

        $products = Product::with('category')
            ->when($isAdmin, fn ($q) => $q->withTrashed())
            ->latest()
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
            ->paginate(max(1, min($request->integer('per_page', 15) ?: 15, 100)));

        return response()->json([
            'data' => $products,
            'message' => 'Products retrieved successfully',
        ]);
    }

    private function deleteCloudinaryImage(?string $publicId)
    {
        if (!$publicId) {
            return;
        }

        Cloudinary::destroy($publicId, [
            'invalidate' => true
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ProductStoreRequest $request)
    {
        $image = null;

        try {
            $data = $request->validated();
            unset($data['image']);
            if ($request->hasFile('image')) {
                $image = $request->file('image')
                    ->storeOnCloudinary('products');

                $data['image_url'] = $image->getSecurePath();
                $data['image_id'] = $image->getPublicId();
            }

            $product = DB::transaction(function () use ($data) {
                return Product::create($data);
            });

            return response()->json([
                'data' => $product,
                'message' => 'Product created successfully',
            ], 201);

        } catch (QueryException $e) {
            if ($image) {
                try {
                    $this->deleteCloudinaryImage($image->getPublicId());
                } catch (\Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            if (($e->errorInfo[1] ?? null) === 1062) {
                return response()->json([
                    'message' => 'A product with this name already exists.',
                ], 422);
            }

            report($e);

            return response()->json([
                'message' => 'Failed to create product.',
            ], 500);
        } catch (\Throwable $e) {
            report($e);

            if ($image) {
                try{
                    $this->deleteCloudinaryImage(
                        $image->getPublicId()
                    );
                } catch (\Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            return response()->json([
                'message' => 'Failed to create product.',
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show($product)
    {
        $isAdmin = auth('sanctum')->user()?->role === 'admin';
        $model = $isAdmin
            ? Product::withTrashed()->findOrFail($product)
            : Product::findOrFail($product);

        return response()->json([
            'data' => $model->load('category'),
            'message' => 'Product retrieved successfully',
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Product $product)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ProductUpdateRequest $request, Product $product)
    {
        $image = null;
        $oldImageId = $product->image_id;
        try{
            $data = $request->validated();
            unset($data['image']);

            if($request->hasFile('image')){
                $image = $request->file('image')->storeOnCloudinary('products');
                $data['image_url'] = $image->getSecurePath();
                $data['image_id'] = $image->getPublicId();
            }

            $newProduct = DB::transaction(function() use ($data, $product){
                $product->update($data);
                return $product->refresh();
            });
        }catch (QueryException $e) {
            if ($image) {
                try {
                    $this->deleteCloudinaryImage($image->getPublicId());
                } catch (\Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            if (($e->errorInfo[1] ?? null) === 1062) {
                return response()->json([
                    'message' => 'A product with this name already exists.',
                ], 422);
            }

            report($e);

            return response()->json([
                'message' => 'Failed to update product.',
            ], 500);
        }catch (\Throwable $e) {
            report($e);

            if ($image) {
                try {
                    $this->deleteCloudinaryImage($image->getPublicId());
                } catch (\Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            return response()->json([
                'message' => 'Failed to update product.',
            ], 500);
        }

        if($image && $oldImageId){
            try {
                $this->deleteCloudinaryImage($oldImageId);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        
        return response()->json([
            'data' => $newProduct,
            'message' => 'Product updated successfully',
        ],200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product)
    {
        try {
            DB::transaction(function () use ($product) {
                $product->delete();
            });

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to delete product.',
            ], 500);
        }

        return response()->json([
            'message' => 'Product deleted successfully',
        ], 200);
    }

    public function updateStock(Request $request, $id)
    {
        $data = $request->validate([
            'adjustment' => 'required|integer|not_in:0',
        ]);

        try {
            DB::transaction(function () use ($id, $data) {
                $product = Product::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($product->stock + $data['adjustment'] < 0) {
                    throw ValidationException::withMessages([
                        'adjustment' => 'Adjustment would make stock negative.',
                    ]);
                }
                $product->increment('stock', $data['adjustment']);
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to update product stock.',
            ], 500);
        }

        return response()->json([
            'data' => Product::findOrFail($id),
            'message' => 'Product stock updated successfully',
        ], 200);
    }

    public function restore($id)
    {
        $product = Product::withTrashed()->findOrFail($id);

        if (!$product->trashed()) {
            return response()->json([
                'message' => 'Product is not deleted.',
            ], 422);
        }

        if (Product::where('name', $product->name)->exists()) {
            return response()->json([
                'message' => 'Cannot restore product: another active product already uses this name.',
            ], 409);
        }

        try {
            DB::transaction(function () use ($product) {
                $product->restore();
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return response()->json([
                    'message' => 'Cannot restore product: another active product already uses this name.',
                ], 409);
            }

            report($e);

            return response()->json([
                'message' => 'Failed to restore product.',
            ], 500);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to restore product.',
            ], 500);
        }

        return response()->json([
            'data' => $product->refresh(),
            'message' => 'Product restored successfully',
        ], 200);
    }
}
