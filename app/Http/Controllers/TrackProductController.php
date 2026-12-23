<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class TrackProductController extends Controller
{
    public function index()
    {
        $products = Product::with([
            'brand',
            'parentCategorie',
            'subCategorie',
            'productSerials',
            'warehouse',
            'warehouseRack',
        ])
            ->get();

        return view('/warehouse/track-product/index', compact('products'));
    }

    public function search(Request $request)
    {
        $request->validate([
            'search_term' => 'required|string|min:1|max:255',
        ]);

        $searchTerm = trim($request->search_term);

        try {
            $products = Product::with([
                'brand',
                'parentCategorie',
                'subCategorie',
                'productSerials',
                'warehouse',
                'warehouseRack',
            ])
                // The search box promises "SKU or Serial Number": match either.
                ->where(function ($query) use ($searchTerm) {
                    $query->where('sku', 'LIKE', '%'.$searchTerm.'%')
                        ->orWhereHas('productSerials', function ($serials) use ($searchTerm) {
                            $serials->where('auto_generated_serial', 'LIKE', '%'.$searchTerm.'%')
                                ->orWhere('manual_serial', 'LIKE', '%'.$searchTerm.'%');
                        });
                })
                ->get();
            if ($products->isNotEmpty()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Product found successfully.',
                    'data' => $products,
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'No product found with this SKU or Serial ID.',
                    'data' => [],
                ]);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'An error occurred while searching for products.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
