<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use App\Http\Requests\ProductStoreRequest;
use App\Http\Requests\ProductUpdateRequest;
use Illuminate\Support\Facades\DB;
use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // public route — resolve sanctum user manually; admins also see soft-deleted
        $isAdmin = auth('sanctum')->user()?->role === 'admin';

        $products = Product::with('category')
            ->when($isAdmin, fn ($q) => $q->withTrashed())
            ->latest()
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->string('search').'%'))
            ->paginate(min($request->integer('per_page', 15) ?: 15, 100));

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
    public function show(Product $product)
    {
        return response()->json([
            'data' => $product->load('category'),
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
            $newProduct = DB::transaction(function() use ($request, &$image, $product){
                $data = $request->validated();
                unset($data['image']);
                if($request->hasFile('image')){
                    $image = $request->file('image')->storeOnCloudinary('products');
                    $url = $image->getSecurePath();
                    $imageId = $image->getPublicId();
                    $data['image_url'] = $url;
                    $data['image_id'] = $imageId;
                }
                $product->update($data);
                return $product->refresh();
            });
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
                // soft delete keeps the Cloudinary image so restore() doesn't
                // leave the product with a dead image_url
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

    /**
     * Restore a soft-deleted product.
     */
    public function restore($id)
    {
        $product = Product::withTrashed()->findOrFail($id);

        if (!$product->trashed()) {
            return response()->json([
                'message' => 'Product is not deleted.',
            ], 422);
        }

        // name may have been reused by an active product while this one was deleted
        if (Product::where('name', $product->name)->exists()) {
            return response()->json([
                'message' => 'Cannot restore product: another active product already uses this name.',
            ], 409);
        }

        try {
            DB::transaction(function () use ($product) {
                $product->restore();
            });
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
