<?php

namespace App\Http\Controllers;

use App\EcommerceModel\Branch;
use App\EcommerceModel\Cart;
use App\EcommerceModel\Coupon;
use App\EcommerceModel\CouponCart;
use App\EcommerceModel\DeliveryStatus;
use App\EcommerceModel\GiftCertificate;
use App\EcommerceModel\SalesDetail;
use App\EcommerceModel\SalesHeader;
use App\Services\AuditTrail;
use App\EcommerceModel\SalesPayment;
use App\Http\Requests\ArticlePaginationRequest;
use App\Mail\WelcomeEmail;
use App\Models\Album;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Deliverablecities;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Setting;
use App\Models\Sms;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Intervention\Image\Colors\Rgb\Channels\Red;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class FrontendController extends Controller
{
    public function index()
    {
        // return response()->file(public_path('maintenance.html'));

        $page = Page::where('slug', 'home')->first();

        if (!$page) {
            abort(404);
        }

        $albums = Album::with('banners')->where('name', 'Home Banner')->first();

        return view('v2.page', compact('page', 'albums'));

        // $categories = ProductCategory::where('status', 'PUBLISHED')->get();
        // $blogs = Article::with('category')
        //     ->where('is_blog', 1)
        //     ->where('status', 'Published')
        //     ->where('category_id', '>', 0)
        //     ->latest()
        //     ->limit(10)
        //     ->get();
        // $albums = Album::with('banners')->where('name', 'Home Banner')->first();
        // return view('v2.home', compact('categories', 'blogs', 'albums'));
    }

    public function home()
    {
        $categories = ProductCategory::where('status', 'PUBLISHED')->get();
        $blogs = Article::with('category')
            ->where('is_blog', 1)
            ->where('status', 'Published')
            ->where('category_id', '>', 0)
            ->latest()
            ->limit(10)
            ->get();
        $albums = Album::with('banners')->where('name', 'Home Banner')->first();
        return view('v2.home', compact('categories', 'blogs', 'albums'));
    }

    public function our_story()
    {
        return view('v2.our-story');
    }

    public function our_stores()
    {
        return redirect()->route('home');
        
        $headOffices = Branch::where('is_head_office', 1)->get();
        $branches = Branch::with('numbers')->where('is_head_office', 0)->get();
        $outlets = Branch::where('branch_type', 'Restaurant')->where('is_head_office', 0)->get();
        $malls = Branch::where('branch_type', 'Mall Based Foodcourt')->where('is_head_office', 0)->get();
        $kiosks = Branch::where('branch_type', 'Kiosk')->where('is_head_office', 0)->get();

        $page = Page::where('slug', 'stores')->first();

        return view('v2.our-stores', compact('headOffices', 'branches', 'outlets', 'malls', 'kiosks', 'page'));
    }

    public function lechon_pricelist()
    {
        $products = Product::with([
            'photos',
            'addonProducts' => function ($q) {
                $q->with(['photos']);
            }
        ])
        ->where('category_id', 1)
        ->where('status', 'PUBLISHED')->get();

        foreach ($products as $product) {
            if ($product->addonProducts->isEmpty()) {
                $addonProductIds = DB::table('ecommerce_sales_details')
                    ->select('product_id', DB::raw('COUNT(id) as total'))
                    ->whereIn('sales_header_id', function ($query) use ($product) {
                        $query->select('sales_header_id')
                                ->from('ecommerce_sales_details')
                                ->where('product_id', $product->id);
                    })
                    ->where('product_id', '!=', $product->id)
                    ->groupBy('product_id')
                    ->orderByDesc('total')
                    ->limit(5)
                    ->pluck('product_id');

                $fallbackAddons = Product::whereIn('id', $addonProductIds)
                    ->where('status', 'PUBLISHED')
                    ->with(['photos'])
                    ->get();

                $product->setRelation('addonProducts', $fallbackAddons);
            }
        }

        return view('v2.lechon-pricelist', compact('products'));
    }

    public function lechon_menu()
    {
        $categories = ProductCategory::query()
            ->where('status', 'PUBLISHED')
            ->whereHas('products', function ($q) {
                $q->where('status', 'PUBLISHED');
            })
            ->with([
                'products' => function ($q) {
                    $q->where('status', 'PUBLISHED')
                    ->with([
                        'photos',
                        'addonProducts.photos',
                    ]);
                },
            ])
            ->get();

        foreach ($categories as $category) {
            foreach ($category->products as $product) {
                if ($product->addonProducts->isEmpty()) {
                    $addonProductIds = DB::table('ecommerce_sales_details')
                        ->select('product_id', DB::raw('COUNT(id) as total'))
                        ->whereIn('sales_header_id', function ($query) use ($product) {
                            $query->select('sales_header_id')
                                    ->from('ecommerce_sales_details')
                                    ->where('product_id', $product->id);
                        })
                        ->where('product_id', '!=', $product->id)
                        ->groupBy('product_id')
                        ->orderByDesc('total')
                        ->limit(5)
                        ->pluck('product_id');
        
                    $fallbackAddons = Product::whereIn('id', $addonProductIds)
                        ->where('status', 'PUBLISHED')
                        ->with(['photos'])
                        ->get();
        
                    $product->setRelation('addonProducts', $fallbackAddons);
                }
            }
        }

        return view('v2.lechon-menu', compact('categories'));
    }

    public function checkout()
    {
        $page = 'checkout';

        if (Auth::check() && Auth()->user()->role_id != 6) {
            return redirect()->route('my-account')->with('error', 'You are not allowed to access this page. Please contact support for assistance.');
        }

        if (Auth::check()) {
            $carts = Cart::where('user_id', Auth::id())->with('product.photos')->get();
        } else {
            $carts = collect(session('cart', [])); 
        }

        // Initialize carts with consistent structure
        $cartItems = [];
        $haslechon = false;
        $hasbaka = false;
        $hasMisc = false;
        $hasCochinillo = false;

        if (Auth::check()) {
            $dbCarts = Cart::where('user_id', Auth::id())->with('product.photos')->get();

            foreach ($dbCarts as $cart) {
                $cartItem = [
                    'id' => $cart->id,
                    'product_id' => $cart->product_id,
                    'qty' => $cart->qty,
                    'price' => $cart->price,
                    'paella_price' => $cart->paella_price,
                    'is_free_product' => $cart->is_free_product ?? false,
                    'product' => [
                        'id' => $cart->product->id,
                        'name' => $cart->product->name,
                        'slug' => $cart->product->slug,
                        'category_id' => $cart->product->category_id,
                        'is_misc' => $cart->product->is_misc ?? 0,
                        'paella_price' => $cart->product->paella_price ?? 0,
                        'photos' => $cart->product->photos ?? [],
                    ],
                ];

                $cartItems[] = $cartItem;
            }

            $carts = collect($cartItems);
        } else {
            $sessionCarts = session('cart', []);

            foreach ($sessionCarts as $key => $cart) {
                $cartItem = [
                    'id' => $key,
                    'product_id' => $cart['product_id'] ?? $key,
                    'qty' => $cart['qty'] ?? 1,
                    'price' => $cart['price'] ?? 0,
                    'paella_price' => $cart['paella_price'] ?? 0,
                    'is_free_product' => $cart['is_free_product'] ?? false,
                    'product' => [
                        'id' => $cart['product']['id'] ?? $key,
                        'name' => $cart['product']['name'] ?? 'Product',
                        'slug' => $cart['product']['slug'] ?? '',
                        'category_id' => $cart['product']['category_id'] ?? null,
                        'is_misc' => $cart['product']['is_misc'] ?? 0,
                        'paella_price' => $cart['product']['paella_price'] ?? 0,
                        'photos' => $cart['product']['photos'] ?? [],
                    ],
                ];

                $cartItems[] = $cartItem;

                if (($cart['product']['category_id'] ?? null) == 1) $haslechon = true;
                if (($cart['product']['slug'] ?? '') == 'lechon-baka') $hasbaka = true;
                if (($cart['product']['is_misc'] ?? 0) == 1) $hasMisc = true;
                if (($cart['product_id'] ?? null) === 165) $hasCochinillo = true;
            }

            $carts = collect($cartItems);

        }

        $carts = $carts->reject(function ($item) {
            return data_get($item, 'product_id') == 270;
        })->values();

        $pickupBranches = Branch::where('status', 1)->orderBy('name', 'asc')->where('pickup_branch', 1)->get();

        $deliveryBranches = Branch::where('status', 1)->orderBy('name', 'asc')->where('delivery_branch', 1)->get();

        // $locations = Deliverablecities::distinct()->orderBy('name')->get(['name']);

        $table = (new Deliverablecities)->getTable();

        $pickOnePerName = Deliverablecities::selectRaw('MAX(id) AS id')->where('is_active', 1)
            ->groupBy('name');

        $locations = Deliverablecities::query()
            ->where('is_active', 1)
            ->joinSub($pickOnePerName, 'p', "$table.id", '=', 'p.id')
            ->orderBy("$table.name")
            ->get(); // full rows, unique by name

        $provinces = Deliverablecities::query()
            ->select('province')
            ->where('is_active', 1)
            ->whereNotNull('province')->where('province', '!=', '')
            ->distinct()
            ->orderBy('province')
            ->pluck('province');

        $cities = Deliverablecities::query()
            ->select('city', 'province')
            ->where('is_active', 1)
            ->whereNotNull('city')->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')->get();

        $triples = Deliverablecities::query()
            ->select('city', 'province')
            ->where('is_active', 1)
            ->whereNotNull('city')->where('city', '!=', '')
            ->whereNotNull('province')->where('province', '!=', '')
            ->distinct()
            ->orderBy('city')->orderBy('province')->orderBy('barangay')
            ->get();

        $setting = Setting::first();

        $disabledPickupDates = explode(',', $setting->disable_pickup_dates ?? '');
        $disabledDeliveryDates = explode(',', $setting->disable_delivery_dates ?? '');
        $disabledDeliveryMiscDates = explode(',', $setting->disable_delivery_misc_dates ?? '');

        $haslechon = $carts->contains(function ($cart) {
            return data_get($cart, 'product.category_id') == 1
                || data_get($cart, 'category_id') == 1;
        });


        // check how many baka qty in the cart
        $bakaQty = $carts->reduce(function ($carry, $cart) {
            $slug = data_get($cart, 'product.slug', data_get($cart, 'slug'));
            $qty  = (int) data_get($cart, 'qty', 0);

            if ($slug === 'lechon-baka') {
                return $carry + $qty;
            }

            return $carry;
        }, 0);

        // does cart have lechon-baka?
        $hasbaka = $carts->contains(function ($cart) {
            $slug = data_get($cart, 'product.slug', data_get($cart, 'slug'));

            return $slug === 'lechon-baka';
        });

        // does cart have any misc item?
        $hasMisc = $carts->contains(function ($cart) {
            // is_misc can be on product (DB) or directly on the item (session)
            $isMisc = data_get($cart, 'product.is_misc', data_get($cart, 'is_misc', 0));

            return (int) $isMisc === 1;
        });

        $hasCochinillo = $carts->contains(function ($cart) {
            return data_get($cart, 'product_id') === 165 || data_get($cart, 'product.id') === 165;
        });

        $lechonBakaProduct = Product::find(270);

        $lechonBakaService = $lechonBakaProduct
            ? floatval($lechonBakaProduct->price * ($bakaQty ?? 1))
            : 0;

        $dataPrivacy = Page::where('slug', 'data-privacy')->first();

        $dataPrivacyRender = view('v2.data-privacy', compact('dataPrivacy'))->render();

        $now = now()->toDateTimeString();
$uid = Auth::id();

$extractCouponCategoryData = function ($coupon) {
    $rawValues = [
        $coupon->purchase_product_cat_id ?? null,
        $coupon->purchase_product_cat_ids ?? null,
        $coupon->purchase_category_id ?? null,
        $coupon->purchase_category_ids ?? null,
        $coupon->purchase_category ?? null,
        $coupon->purchase_categories ?? null,
        $coupon->category_id ?? null,
        $coupon->category_ids ?? null,
        $coupon->category ?? null,
        $coupon->categories ?? null,
        $coupon->selected_category_id ?? null,
        $coupon->selected_category_ids ?? null,
        $coupon->selected_categories ?? null,
        $coupon->condition_category_id ?? null,
        $coupon->condition_category_ids ?? null,
        $coupon->condition_category ?? null,
        $coupon->condition_categories ?? null,
        $coupon->total_quantity_category_id ?? null,
        $coupon->total_quantity_category_ids ?? null,
        $coupon->total_quantity_category ?? null,
        $coupon->total_quantity_categories ?? null,
    ];

    $ids = collect([]);
    $names = collect([]);

    $collectValue = function ($value) use (&$collectValue, &$ids, &$names) {
        if (is_null($value)) {
            return;
        }

        if ($value instanceof \Illuminate\Support\Collection) {
            $value = $value->all();
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                $collectValue($item);
            }
            return;
        }

        if (is_object($value)) {
            foreach ([
                'category_id',
                'categoryId',
                'required_category_id',
                'purchase_product_cat_id',
                'purchaseProductCatId',
                'purchase_product_cat_ids',
                'purchaseProductCatIds',
                'purchase_category_id',
                'selected_category_id',
                'condition_category_id',
                'total_quantity_category_id',
                'id',
                'value',
            ] as $key) {
                if (isset($value->{$key}) && trim((string) $value->{$key}) !== '') {
                    $collectValue($value->{$key});
                }
            }

            foreach (['name', 'category_name', 'label', 'text', 'title'] as $key) {
                if (isset($value->{$key}) && trim((string) $value->{$key}) !== '') {
                    $names->push(trim((string) $value->{$key}));
                }
            }

            if (isset($value->pivot)) {
                $collectValue($value->pivot);
            }

            return;
        }

        $text = trim((string) $value);

        if ($text === '' || in_array(strtolower($text), ['null', 'undefined', '[]', '{}'], true)) {
            return;
        }

        if (((substr($text, 0, 1) === '[') && (substr($text, -1) === ']')) || ((substr($text, 0, 1) === '{') && (substr($text, -1) === '}'))) {
            $decoded = json_decode($text);
            if (json_last_error() === JSON_ERROR_NONE) {
                $collectValue($decoded);
                return;
            }
        }

        foreach (preg_split('/[|,]/', $text) as $part) {
            $part = trim((string) $part);

            if ($part === '') {
                continue;
            }

            if (ctype_digit($part)) {
                $ids->push($part);
            } elseif (!in_array(strtolower($part), ['all', 'any', 'none', 'n/a', 'na', '-'], true)) {
                $names->push($part);
            }
        }
    };

    foreach ($rawValues as $rawValue) {
        $collectValue($rawValue);
    }

    $ids = $ids
        ->map(fn ($id) => trim((string) $id))
        ->filter(fn ($id) => $id !== '' && ctype_digit($id))
        ->unique()
        ->values();

    $names = $names
        ->map(fn ($name) => trim((string) $name))
        ->filter(fn ($name) => $name !== '')
        ->unique()
        ->values();

    /*
    |--------------------------------------------------------------------------
    | Safety fallback
    |--------------------------------------------------------------------------
    | The checkout must match category by ID. If older coupon records only saved
    | the category name, resolve that name to the category ID on the server.
    | This avoids qualifying a "Party Trays" coupon against all cart items.
    |--------------------------------------------------------------------------
    */
    if ($names->isNotEmpty()) {
        foreach (['product_categories', 'categories', 'ecommerce_product_categories', 'product_category'] as $tableName) {
            try {
                $schema = DB::getSchemaBuilder();

                if (!$schema->hasTable($tableName)) {
                    continue;
                }

                $columns = $schema->getColumnListing($tableName);

                if (!in_array('id', $columns, true) || !in_array('name', $columns, true)) {
                    continue;
                }

                $matchedIds = DB::table($tableName)
                    ->whereIn(DB::raw('LOWER(TRIM(name))'), $names->map(fn ($name) => strtolower(trim($name)))->all())
                    ->pluck('id')
                    ->map(fn ($id) => trim((string) $id))
                    ->filter(fn ($id) => $id !== '' && ctype_digit($id));

                if ($matchedIds->isNotEmpty()) {
                    $ids = $ids->merge($matchedIds)->unique()->values();
                    break;
                }
            } catch (\Throwable $e) {
                // Ignore table-name fallbacks that do not exist on this project.
            }
        }
    }

    $hasCategoryCondition = $ids->isNotEmpty() || $names->isNotEmpty();

    return [
        'ids' => $ids->values()->all(),
        'names' => $names->values()->all(),
        'has_condition' => $hasCategoryCondition,
    ];
};


$extractCouponProductData = function ($coupon) {
    $rawValues = [
        $coupon->purchase_product_id ?? null,
        $coupon->purchase_product_ids ?? null,
        $coupon->purchase_product ?? null,
        $coupon->purchase_products ?? null,
        $coupon->selected_product_id ?? null,
        $coupon->selected_product_ids ?? null,
        $coupon->selected_products ?? null,
        $coupon->condition_product_id ?? null,
        $coupon->condition_product_ids ?? null,
        $coupon->condition_product ?? null,
        $coupon->condition_products ?? null,
        $coupon->total_quantity_product_id ?? null,
        $coupon->total_quantity_product_ids ?? null,
        $coupon->total_quantity_product ?? null,
        $coupon->total_quantity_products ?? null,
    ];

    /*
    |--------------------------------------------------------------------------
    | Optional legacy fallback
    |--------------------------------------------------------------------------
    | Some older coupon records used product_id/product_ids for the purchase
    | condition. Do not use free_product_id here because that is the reward item.
    | If product_id matches a free reward product, ignore it to avoid validating
    | against Fresh Lumpia instead of the required purchase product like Bopis.
    |--------------------------------------------------------------------------
    */
    $freeRewardIds = collect(preg_split('/[|,]/', (string) ($coupon->free_product_id ?? '')))
        ->map(fn ($id) => trim((string) $id))
        ->filter(fn ($id) => $id !== '' && ctype_digit($id))
        ->values();

    foreach (['product_id', 'product_ids'] as $fieldName) {
        if (!isset($coupon->{$fieldName}) || trim((string) $coupon->{$fieldName}) === '') {
            continue;
        }

        $legacyIds = collect(preg_split('/[|,]/', (string) $coupon->{$fieldName}))
            ->map(fn ($id) => trim((string) $id))
            ->filter(fn ($id) => $id !== '' && ctype_digit($id))
            ->values();

        if ($legacyIds->isNotEmpty() && $legacyIds->diff($freeRewardIds)->isEmpty()) {
            continue;
        }

        $rawValues[] = $coupon->{$fieldName};
    }

    $ids = collect([]);
    $names = collect([]);

    $collectValue = function ($value) use (&$collectValue, &$ids, &$names) {
        if (is_null($value)) {
            return;
        }

        if ($value instanceof \Illuminate\Support\Collection) {
            $value = $value->all();
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                $collectValue($item);
            }
            return;
        }

        if (is_object($value)) {
            foreach ([
                'product_id',
                'productId',
                'required_product_id',
                'requiredProductId',
                'purchase_product_id',
                'purchaseProductId',
                'selected_product_id',
                'selectedProductId',
                'condition_product_id',
                'conditionProductId',
                'total_quantity_product_id',
                'totalQuantityProductId',
                'id',
                'value',
            ] as $key) {
                if (isset($value->{$key}) && trim((string) $value->{$key}) !== '') {
                    $collectValue($value->{$key});
                }
            }

            foreach (['name', 'product_name', 'label', 'text', 'title'] as $key) {
                if (isset($value->{$key}) && trim((string) $value->{$key}) !== '') {
                    $names->push(trim((string) $value->{$key}));
                }
            }

            if (isset($value->product)) {
                $collectValue($value->product);
            }

            if (isset($value->pivot)) {
                $collectValue($value->pivot);
            }

            return;
        }

        $text = trim((string) $value);

        if ($text === '' || in_array(strtolower($text), ['null', 'undefined', '[]', '{}'], true)) {
            return;
        }

        if (((substr($text, 0, 1) === '[') && (substr($text, -1) === ']')) || ((substr($text, 0, 1) === '{') && (substr($text, -1) === '}'))) {
            $decoded = json_decode($text);
            if (json_last_error() === JSON_ERROR_NONE) {
                $collectValue($decoded);
                return;
            }
        }

        foreach (preg_split('/[|,]/', $text) as $part) {
            $part = trim((string) $part);

            if ($part === '') {
                continue;
            }

            if (ctype_digit($part)) {
                $ids->push($part);
            } elseif (!in_array(strtolower($part), ['all', 'any', 'none', 'n/a', 'na', '-'], true)) {
                $names->push($part);
            }
        }
    };

    foreach ($rawValues as $rawValue) {
        $collectValue($rawValue);
    }

    $ids = $ids
        ->map(fn ($id) => trim((string) $id))
        ->filter(fn ($id) => $id !== '' && ctype_digit($id))
        ->unique()
        ->values();

    $names = $names
        ->map(fn ($name) => trim((string) $name))
        ->filter(fn ($name) => $name !== '')
        ->unique()
        ->values();

    /*
    |--------------------------------------------------------------------------
    | Safety fallback for old coupon records
    |--------------------------------------------------------------------------
    | The checkout frontend matches product requirements by ID. If the coupon
    | saved only the product name, such as "Bopis", resolve that product name
    | to its real Product ID here before sending the coupon to the checkout view.
    |--------------------------------------------------------------------------
    */
    if ($names->isNotEmpty()) {
        try {
            $matchedIds = Product::query()
                ->whereIn(DB::raw('LOWER(TRIM(name))'), $names->map(fn ($name) => strtolower(trim($name)))->all())
                ->pluck('id')
                ->map(fn ($id) => trim((string) $id))
                ->filter(fn ($id) => $id !== '' && ctype_digit($id));

            if ($matchedIds->isNotEmpty()) {
                $ids = $ids->merge($matchedIds)->unique()->values();
            }
        } catch (\Throwable $e) {
            // If Product lookup fails, keep the original IDs only.
        }
    }

    $hasProductCondition = $ids->isNotEmpty() || $names->isNotEmpty();

    return [
        'ids' => $ids->values()->all(),
        'names' => $names->values()->all(),
        'has_condition' => $hasProductCondition,
    ];
};

$formatCoupon = function ($coupon, $uid) use ($extractCouponCategoryData, $extractCouponProductData) {
    /*
    |--------------------------------------------------------------------------
    | COUPON USAGE LIMITS
    |--------------------------------------------------------------------------
    | Count usage from PAID orders only.
    |--------------------------------------------------------------------------
    */
    $totalUsed = CouponCart::from('coupon_cart as cc')
        ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
        ->where('cc.coupon_id', $coupon->id)
        ->whereNotNull('cc.sales_header_id')
        ->where('cc.total_usage', '>', 0)
        ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
        ->sum('cc.total_usage');

    $customerUsed = CouponCart::from('coupon_cart as cc')
        ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
        ->where('cc.coupon_id', $coupon->id)
        ->where('cc.customer_id', $uid)
        ->whereNotNull('cc.sales_header_id')
        ->where('cc.total_usage', '>', 0)
        ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
        ->sum('cc.total_usage');

    $free_products = collect([]);

    if ($coupon->free_product_id) {
        $freeProductIds = explode('|', $coupon->free_product_id);
        $freeProductIds = array_filter($freeProductIds, function ($val) {
            return !is_null($val) && $val !== '';
        });

        $free_products = Product::with('photos')
            ->whereIn('id', $freeProductIds)
            ->get();
    }

    // Product/category purchase conditions must be sent by ID, not by display name.
    // If old data saved only the name, these extractors try to resolve it to an ID.
    $productData = $extractCouponProductData($coupon);
    $purchaseProductIds = $productData['ids'];
    $purchaseProductNames = $productData['names'];
    $hasProductCondition = $productData['has_condition'];
    $purchaseProductValue = implode('|', $purchaseProductIds);

    $categoryData = $extractCouponCategoryData($coupon);
    $purchaseCategoryIds = $categoryData['ids'];
    $purchaseCategoryNames = $categoryData['names'];
    $hasCategoryCondition = $categoryData['has_condition'];
    $purchaseCategoryValue = implode('|', $purchaseCategoryIds);

    return [
        'id' => $coupon->id,
        'code' => $coupon->coupon_code,
        'name' => $coupon->name,
        'description' => $coupon->description,
        'terms' => $coupon->terms_and_conditions,

        'type' => $coupon->amount_discount_type == 1 ? 'amount' : 'product',

        'discount_type' => $coupon->reward == 'free-shipping-optn'
            ? ($coupon->location_discount_type == 'partial' ? 'amount' : 'percent')
            : ($coupon->percentage > 0 ? 'percent' : 'amount'),

        'discount' => $coupon->percentage > 0 ? $coupon->percentage : $coupon->amount,

        'applies_to' => $coupon->free_product_id
            ? 'free_product'
            : (!empty($purchaseProductIds) ? 'product' : (!empty($purchaseCategoryIds) ? 'category' : 'cart')),

        'purchase_product_id' => $purchaseProductValue,
        'purchase_product_ids' => $purchaseProductIds,
        'purchase_product_names' => $purchaseProductNames,
        'product_id' => $purchaseProductValue,
        'product_ids' => $purchaseProductIds,
        'product_names' => $purchaseProductNames,
        'has_product_condition' => $hasProductCondition,
        'purchase_product_cat_id' => $purchaseCategoryValue,
        'purchase_product_cat_ids' => $purchaseCategoryIds,
        'purchase_category_id' => $purchaseCategoryValue,
        'purchase_category_ids' => $purchaseCategoryIds,
        'purchase_category_names' => $purchaseCategoryNames,
        'category_id' => $purchaseCategoryValue,
        'category_ids' => $purchaseCategoryIds,
        'category_names' => $purchaseCategoryNames,
        'has_category_condition' => $hasCategoryCondition,
        'free_products' => $free_products,

        'combination_allowed' => $coupon->combination == 1,

        'total_usage_limit' => (int) ($coupon->usage_limit ?? 0),
        'total_usage_used' => (int) $totalUsed,

        'customer_usage_limit' => (int) ($coupon->customer_limit ?? 0),
        'customer_limit' => (int) ($coupon->customer_limit ?? 0),
        'customer_usage_used' => (int) $customerUsed,
        'customer_used' => (int) $customerUsed,

        // Keep the real DB status. Do not hard-code this as "valid",
        // because the checkout frontend uses this to hide inactive coupons.
        'status' => strtoupper(trim((string) ($coupon->status ?? ''))),
        'is_active' => strtoupper(trim((string) ($coupon->status ?? ''))) === 'ACTIVE',
        'is_currently_valid' => (int) ($coupon->is_currently_valid ?? 1),
        'location' => $coupon->location,
        'reward' => $coupon->reward,

        'free_shipping' => $coupon->reward == 'free-shipping-optn',

        'free_shipping_discount_amount' => $coupon->reward == 'free-shipping-optn'
            ? ($coupon->location_discount_type == 'partial' ? $coupon->location_discount_amount : 100)
            : 0,

        'activation_type' => $coupon->activation_type,
        'shipping_method' => $coupon->shipping_method,

        'purchase_amount' => $coupon->purchase_amount,
        'purchase_qty' => $coupon->purchase_qty,
        'purchase_qty_type' => $coupon->purchase_qty_type,
        'exclude_category_id' => $coupon->exclude_category_id,

        'auto_applied' => $coupon->activation_type === 'auto',

        'start_date' => $coupon->start_date,
        'start_time' => $coupon->start_time,
        'end_date' => $coupon->end_date,
        'end_time' => $coupon->end_time,
    ];
};

$eligibleGiftCheques = DB::table('gift_certificate')
    ->whereNull('deleted_at')
    ->whereRaw('LOWER(TRIM(status)) = ?', ['unused'])
    ->get()
    ->map(function ($gc) {
        return [
            'id' => $gc->id,
            'code' => $gc->code,
            'amount' => (float) $gc->amount,
            'gc_type' => $gc->gc_type,
            'status' => $gc->status,
        ];
    })
    ->values();

/*
|--------------------------------------------------------------------------
| REGULAR COUPONS
|--------------------------------------------------------------------------
| Manual coupons are blocked when inactive, expired, outside customer scope,
| over the total usage limit, or over the customer usage limit.
| Usage counts PAID orders only.
|--------------------------------------------------------------------------
*/
$eligibleCoupons = Coupon::query()
    ->withoutGlobalScope(SoftDeletingScope::class)
    ->from('coupons as c')
    ->whereNull('c.deleted_at')
    ->where('c.activation_type', '<>', 'auto')
    ->whereRaw("UPPER(TRIM(COALESCE(c.status, ''))) = ?", ['ACTIVE'])
    ->where(function ($q) use ($uid) {
        $q->whereNull('c.customer_scope')
            ->orWhere('c.customer_scope', 'all')
            ->orWhere(function ($x) use ($uid) {
                $x->where('c.customer_scope', 'specific')
                    ->whereRaw(
                        "FIND_IN_SET(?, REPLACE(REPLACE(c.scope_customer_id, ' ', ''), '|', ','))",
                        [$uid]
                    );
            });
    })
    ->select('c.*')
    ->selectRaw("
        CASE
            WHEN UPPER(TRIM(COALESCE(c.status, ''))) <> 'ACTIVE' THEN 0
            WHEN COALESCE(
                    STR_TO_DATE(CONCAT(c.start_date,' ', c.start_time), '%Y-%m-%d %H:%i:%s'),
                    STR_TO_DATE(CONCAT(c.start_date,' ', c.start_time, ':00'), '%Y-%m-%d %H:%i:%s')
                ) > NOW() THEN 0
            WHEN COALESCE(
                    STR_TO_DATE(CONCAT(c.end_date,' ', c.end_time), '%Y-%m-%d %H:%i:%s'),
                    STR_TO_DATE(CONCAT(c.end_date,' ', c.end_time, ':00'), '%Y-%m-%d %H:%i:%s')
                ) < NOW() THEN 0
            ELSE 1
        END AS is_currently_valid
    ")
    ->get()
    ->filter(function ($coupon) use ($uid) {
        if ($coupon->is_currently_valid != 1) {
            return false;
        }

        $totalUsed = CouponCart::from('coupon_cart as cc')
            ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
            ->where('cc.coupon_id', $coupon->id)
            ->whereNotNull('cc.sales_header_id')
            ->where('cc.total_usage', '>', 0)
            ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
            ->sum('cc.total_usage');

        if (
            !is_null($coupon->usage_limit) &&
            (int) $coupon->usage_limit > 0 &&
            $totalUsed >= (int) $coupon->usage_limit
        ) {
            return false;
        }

        $customerUsed = CouponCart::from('coupon_cart as cc')
            ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
            ->where('cc.coupon_id', $coupon->id)
            ->where('cc.customer_id', $uid)
            ->whereNotNull('cc.sales_header_id')
            ->where('cc.total_usage', '>', 0)
            ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
            ->sum('cc.total_usage');

        if (
            !is_null($coupon->customer_limit) &&
            (int) $coupon->customer_limit > 0 &&
            $customerUsed >= (int) $coupon->customer_limit
        ) {
            return false;
        }

        return true;
    })
    ->values();

$formattedEligibleCoupons = collect(
    $eligibleCoupons
        ->map(fn ($coupon) => $formatCoupon($coupon, $uid))
        ->values()
        ->all()
);



$eligibleCoupons = $formattedEligibleCoupons
    ->filter(function ($coupon) {
        return strtoupper(trim((string) ($coupon['status'] ?? ''))) === 'ACTIVE'
            && (bool) ($coupon['is_active'] ?? false)
            && (int) ($coupon['is_currently_valid'] ?? 1) === 1;
    })
    ->values();

if ($haslechon) {
    $eligibleCoupons = collect([]);
}

/*
|--------------------------------------------------------------------------
| AUTO COUPONS
|--------------------------------------------------------------------------
| Auto coupons are blocked when outside customer scope, over the total usage
| limit, or over the customer usage limit. Usage counts PAID orders only.
|--------------------------------------------------------------------------
*/
$autoCoupons = Coupon::query()
    ->where('activation_type', 'auto')
    ->whereRaw("UPPER(TRIM(COALESCE(status, ''))) = ?", ['ACTIVE'])
    ->whereRaw("
        (
            COALESCE(
                STR_TO_DATE(CONCAT(start_date,' ', start_time), '%Y-%m-%d %H:%i:%s'),
                STR_TO_DATE(CONCAT(start_date,' ', start_time, ':00'), '%Y-%m-%d %H:%i:%s')
            ) IS NULL
            OR COALESCE(
                STR_TO_DATE(CONCAT(start_date,' ', start_time), '%Y-%m-%d %H:%i:%s'),
                STR_TO_DATE(CONCAT(start_date,' ', start_time, ':00'), '%Y-%m-%d %H:%i:%s')
            ) <= NOW()
        )
    ")
    ->whereRaw("
        (
            COALESCE(
                STR_TO_DATE(CONCAT(end_date,' ', end_time), '%Y-%m-%d %H:%i:%s'),
                STR_TO_DATE(CONCAT(end_date,' ', end_time, ':00'), '%Y-%m-%d %H:%i:%s')
            ) IS NULL
            OR COALESCE(
                STR_TO_DATE(CONCAT(end_date,' ', end_time), '%Y-%m-%d %H:%i:%s'),
                STR_TO_DATE(CONCAT(end_date,' ', end_time, ':00'), '%Y-%m-%d %H:%i:%s')
            ) >= NOW()
        )
    ")
    ->where(function ($q) use ($uid) {
        $q->whereNull('customer_scope')
            ->orWhere('customer_scope', 'all')
            ->orWhere(function ($x) use ($uid) {
                $x->where('customer_scope', 'specific')
                    ->whereRaw(
                        "FIND_IN_SET(?, REPLACE(REPLACE(scope_customer_id, ' ', ''), '|', ','))",
                        [$uid]
                    );
            });
    })
    ->get();

$eligibleAutoCoupons = collect([]);

if ($carts->count() > 0) {
    $cartQty = $carts->sum('qty');

    $cartTotal = $carts->sum(function ($item) {
        $price = $item['price'] ?? 0;
        $qty = $item['qty'] ?? 1;
        $paellaPrice = ($item['paella_price'] > 0)
            ? ($item['product']['paella_price'] ?? 0)
            : 0;

        return (($price + $paellaPrice) * $qty);
    });

    $cartProductIds = $carts->pluck('product_id')
        ->map(fn ($id) => (string) $id)
        ->toArray();

    $cartCategoryIds = $carts
        ->map(function ($item) {
            return data_get($item, 'product.category_id', data_get($item, 'category_id'));
        })
        ->map(fn ($id) => trim((string) $id))
        ->filter(fn ($id) => $id !== '' && ctype_digit($id))
        ->values()
        ->toArray();

    $cartHasExcludedCategory = $carts->contains(function ($item) {
        return isset($item['product']['category_id']) && $item['product']['category_id'] == 1;
    });

    $quantityRuleFails = static function ($actualQty, $requiredQty, $quantityType) {
        $actualQty = (int) $actualQty;
        $requiredQty = (int) $requiredQty;
        $quantityType = strtolower(trim((string) $quantityType));

        if (in_array($quantityType, ['max', 'maximum'], true)) {
            return $actualQty > $requiredQty;
        }

        // Treat an empty/unknown type as a minimum rule. Purchase quantity
        // conditions in the coupon form are minimum rules by default.
        return $actualQty < $requiredQty;
    };

    if (!$cartHasExcludedCategory) {
        foreach ($autoCoupons as $coupon) {
            /*
            |--------------------------------------------------------------------------
            | Total usage limit check - PAID orders only
            |--------------------------------------------------------------------------
            */
            $totalUsed = CouponCart::from('coupon_cart as cc')
                ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
                ->where('cc.coupon_id', $coupon->id)
                ->whereNotNull('cc.sales_header_id')
                ->where('cc.total_usage', '>', 0)
                ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
                ->sum('cc.total_usage');

           if (
                !is_null($coupon->usage_limit) &&
                (int) $coupon->usage_limit > 0 &&
                $totalUsed >= (int) $coupon->usage_limit
            ) {
                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | Customer usage limit check - PAID orders only
            |--------------------------------------------------------------------------
            */
            $customerUsed = CouponCart::from('coupon_cart as cc')
                ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
                ->where('cc.coupon_id', $coupon->id)
                ->where('cc.customer_id', $uid)
                ->whereNotNull('cc.sales_header_id')
                ->where('cc.total_usage', '>', 0)
                ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
                ->sum('cc.total_usage');

            if (
                !is_null($coupon->customer_limit) &&
                (int) $coupon->customer_limit > 0 &&
                $customerUsed >= (int) $coupon->customer_limit
            ) {
                continue;
            }


            $shouldSkip = false;

            if ($coupon->purchase_combination) {
                $combi = collect(preg_split('/[|,]/', (string) $coupon->purchase_combination))
                    ->map(fn ($condition) => strtolower(trim((string) $condition)))
                    ->filter()
                    ->values();

                /*
                |----------------------------------------------------------------------
                | Product quantity must be checked against the purchase product
                |----------------------------------------------------------------------
                | Use the numeric purchase_product_id saved by the coupon form. Never
                | let the total quantity of unrelated cart products satisfy this rule.
                | The purchase and free product may legitimately be the same product.
                |----------------------------------------------------------------------
                */
                $requiredProductIds = collect(
                    preg_split('/[|,]/', (string) ($coupon->purchase_product_id ?? ''))
                )
                    ->map(fn ($id) => trim((string) $id))
                    ->filter(fn ($id) => $id !== '' && ctype_digit($id))
                    ->unique()
                    ->values();

                $categoryData = $extractCouponCategoryData($coupon);
                $requiredCategoryIds = collect($categoryData['ids'])
                    ->map(fn ($id) => trim((string) $id))
                    ->filter(fn ($id) => $id !== '' && ctype_digit($id))
                    ->unique()
                    ->values();

                $hasProductCondition = $combi->contains('product');
                $hasCategoryCondition = $combi->contains('category');

                // Fail closed when the coupon says Product/Category is required but
                // its corresponding numeric ID was not saved.
                if ($hasProductCondition && $requiredProductIds->isEmpty()) {
                    $shouldSkip = true;
                }

                if (!$shouldSkip && $hasCategoryCondition && $requiredCategoryIds->isEmpty()) {
                    $shouldSkip = true;
                }

                if (
                    !$shouldSkip &&
                    $combi->contains('amount') &&
                    $coupon->purchase_amount &&
                    $coupon->purchase_amount > 0 &&
                    $cartTotal < $coupon->purchase_amount
                ) {
                    $shouldSkip = true;
                }

                $requiredQty = (int) ($coupon->purchase_qty ?? 0);

                if (!$shouldSkip && $requiredQty > 0) {
                    if ($hasProductCondition) {
                        foreach ($requiredProductIds as $requiredProductId) {
                            $matchingPurchaseQty = $carts->sum(function ($item) use ($requiredProductId) {
                                $cartProductId = trim((string) data_get(
                                    $item,
                                    'product_id',
                                    data_get($item, 'product.id', '')
                                ));

                                return $cartProductId === (string) $requiredProductId
                                    ? (int) data_get($item, 'qty', 1)
                                    : 0;
                            });

                            if ($quantityRuleFails(
                                $matchingPurchaseQty,
                                $requiredQty,
                                $coupon->purchase_qty_type
                            )) {
                                $shouldSkip = true;
                                break;
                            }
                        }
                    }

                    if (!$shouldSkip && $hasCategoryCondition) {
                        foreach ($requiredCategoryIds as $requiredCategoryId) {
                            $matchingPurchaseQty = $carts->sum(function ($item) use ($requiredCategoryId) {
                                $cartCategoryId = trim((string) data_get(
                                    $item,
                                    'product.category_id',
                                    data_get($item, 'category_id', '')
                                ));

                                return $cartCategoryId === (string) $requiredCategoryId
                                    ? (int) data_get($item, 'qty', 1)
                                    : 0;
                            });

                            if ($quantityRuleFails(
                                $matchingPurchaseQty,
                                $requiredQty,
                                $coupon->purchase_qty_type
                            )) {
                                $shouldSkip = true;
                                break;
                            }
                        }
                    }

                    // A coupon with only Total Quantity selected still uses the cart
                    // total. Product/Category coupons never use this fallback.
                    if (
                        !$hasProductCondition &&
                        !$hasCategoryCondition &&
                        $quantityRuleFails($cartQty, $requiredQty, $coupon->purchase_qty_type)
                    ) {
                        $shouldSkip = true;
                    }
                }
            }

            if ($shouldSkip) {
                continue;
            }

            $eligibleAutoCoupons->push($formatCoupon($coupon, $uid));
        }
    }
}



        $minimum_order_amount_door_to_door = $setting ? $setting->minimum_order : 0;
        $minimum_order_amount_pickup = $setting ? $setting->minimum_order_pickup : 0;
        $minimum_processing_hours = $setting ? $setting->minimum_processing_hours : 24;
        $minimum_processing_hours_misc = $setting ? $setting->minimum_processing_hours_misc : 12;
        $minimum_processing_hours_baka = $setting ? $setting->minimum_processing_hours_baka : 72;
        $minimum_order_misc = $setting ? $setting->minimum_order_misc : 0;

        $lechonBakaProduct = Product::find(270);

        $lechonBakaService = $lechonBakaProduct
            ? floatval($lechonBakaProduct->price * ($bakaQty ?? 1))
            : 0;

        $sale = null;

        if (session()->has('edit_sales_header_id') && !empty(session()->get('edit_sales_header_id'))) {
            $sale = SalesHeader::with(['items', 'items.product'])->find(session()->get('edit_sales_header_id'));
        }
        $eligibleAutoCoupons = $eligibleAutoCoupons
        ->filter(function ($coupon) {
            return strtoupper(trim((string) ($coupon['status'] ?? ''))) === 'ACTIVE'
                && (bool) ($coupon['is_active'] ?? false)
                && (int) ($coupon['is_currently_valid'] ?? 1) === 1;
        })
        ->values();

        $allCoupons = $eligibleCoupons
        ->merge($eligibleAutoCoupons)
        ->values();

        return view('v2.checkout.checkout', compact(
            'sale',
            'triples', 
            'provinces', 
            'cities', 
            'page', 
            'dataPrivacyRender', 
            'carts', 
            'pickupBranches', 
            'locations', 
            'deliveryBranches', 
            'disabledPickupDates', 
            'disabledDeliveryDates', 
            'disabledDeliveryMiscDates', 
            'haslechon', 
            'hasbaka', 
            'hasMisc', 
            'eligibleCoupons', 
            'eligibleAutoCoupons',
            'allCoupons',
            'minimum_order_amount_door_to_door',
            'minimum_order_amount_pickup',
            'minimum_processing_hours',
            'minimum_processing_hours_misc',
            'minimum_processing_hours_baka',
            'minimum_order_misc',
            'hasCochinillo',
            'eligibleGiftCheques',
            'lechonBakaService'
            )
        );
    }


    public function confirmation($id)
    {
    $page = 'confirmation';

    $undecodeId = $id;
    
    if (ctype_digit($id)) {
        $id = $undecodeId;
    } else {
        $id = base64_decode($id);
    }
    
    $sales = SalesHeader::where('id', $id)
        ->with('deliveryAddress', 'items', 'couponUsed')
        ->first();

    if (!$sales) {
        abort(404);
    }

    $gc = GiftCertificate::where('sales_header_id', $id)->get();

    $salesPayments = SalesPayment::where('sales_header_id',$id)->where('status', '!=', 'CANCELLED')->get();

    $salesDetails = SalesDetail::with('product.photos')
        ->where('sales_header_id', $id)
        ->get();

    $totalPayment = SalesPayment::where('sales_header_id',$id)->where('status', 'PAID')->where('is_discount', 0)->sum('amount');

    $deliveries = DeliveryStatus::where('order_id', $id)->get();

    $totalNet = SalesHeader::where('id', $id)->sum('net_amount');

    /*
    |--------------------------------------------------------------------------
    | Used Coupons
    |--------------------------------------------------------------------------
    | This is needed by the confirmation blade to display:
    | - coupon name/code
    | - discount amount
    | - free item value label
    */
    $usedCoupons = CouponCart::with('coupon')
        ->where('sales_header_id', $id)
        ->whereNotNull('coupon_id')
        ->where('coupon_id', '>', 0)
        ->whereNotNull('coupon_code')
        ->where('coupon_code', '!=', '')
        ->get();

    /*
    |--------------------------------------------------------------------------
    | Add display price for free product coupons
    |--------------------------------------------------------------------------
    | If sales_details.price is 0, we get the real product price
    | from coupon.free_product_id as label only.
    */
    $usedCoupons = $usedCoupons->map(function ($usedCoupon) use ($salesDetails) {
        $usedCoupon->free_item_value = 0;
        $usedCoupon->free_item_name = null;

        $reward = $usedCoupon->coupon->reward ?? null;

        if ($reward === 'free-product-optn') {
            $productIds = [];

            if (!empty($usedCoupon->coupon->free_product_id)) {
                $productIds = explode('|', $usedCoupon->coupon->free_product_id);
            }

            $freeProductId = $usedCoupon->product_id ?? ($productIds[0] ?? null);

            if ($freeProductId) {
                $freeDetail = $salesDetails->firstWhere('product_id', $freeProductId);

                if ($freeDetail) {
                    $usedCoupon->free_item_name = $freeDetail->product_name ?? $freeDetail->product->name ?? null;

                    $usedCoupon->free_item_value = $freeDetail->price > 0
                        ? $freeDetail->price
                        : ($freeDetail->product->price ?? 0);
                }

                if ($usedCoupon->free_item_value <= 0) {
                    $product = Product::find($freeProductId);

                    if ($product) {
                        $usedCoupon->free_item_name = $usedCoupon->free_item_name ?? $product->name;
                        $usedCoupon->free_item_value = $product->price ?? 0;
                    }
                }
            }

            if ($usedCoupon->free_item_value <= 0) {
                $usedCoupon->free_item_value = $usedCoupon->discount_used ?? 0;
            }
        }

        return $usedCoupon;
    });

    $couponDiscountTotal = $usedCoupons->sum(function ($coupon) {
        return (float) ($coupon->discount_used ?? 0);
    });

    if ($totalNet <= $totalPayment) {
        $status = 'PAID';
    } else {
        $status = 'UNPAID';

        if ($totalPayment > 0) {
            $status = 'PARTIAL';
        }
    }

    return view('v2.confirmation', compact(
        'page',
        'sales',
        'salesPayments',
        'salesDetails',
        'status',
        'deliveries',
        'gc',
        'totalPayment',
        'totalNet',
        'usedCoupons',
        'couponDiscountTotal'
    ));
}

    public function login()
    {
        $page = 'login';

        if (Auth::check()) {
            return redirect()->intended(route('my-account'));
        }

        return view('v2.login', compact('page'));
    }

    public function logout()
    {
        Auth::logout();

        return redirect(route('home'));
    }

    public function forgot_password()
    {
        $page = 'forgot-password';
        return view('v2.forgot-password', compact('page'));
    }

    public function signup()
    {
        $page = 'signup';
        $dataPrivacy = Page::where('slug', 'data-privacy')->first();

        $dataPrivacyRender = view('v2.data-privacy', compact('dataPrivacy'))->render();
        return view('v2.signup', compact('page', 'dataPrivacyRender'));
    }

    public function my_account(Request $request)
    {
        $page = 'my-account';

        $request->session()->forget('redirect_after_login');
        
        if (!Auth::check()) {
            return redirect()->route('login', ['redirect' => $request->fullUrl()]);
        }

        return view('v2.my-account', compact('page'));
    }

    public function my_coupons(Request $request)
    {
        $page = 'my-coupons';

        $request->session()->forget('redirect_after_login');

        if (!Auth::check()) {
            return redirect()->route('login', ['redirect' => $request->fullUrl()]);
        }

        $now = now()->toDateTimeString();
        $uid = Auth::id();

        $eligibleCoupons = Coupon::query()
            ->where('status', 'ACTIVE')
            ->whereRaw("CONCAT(start_date, ' ', start_time) <= ?", [$now])
            ->whereRaw("CONCAT(end_date, ' ', end_time) >= ?", [$now])
            ->where(function ($q) use ($uid) {
                // visible to everyone
                $q->whereNull('customer_scope')->orWhere('customer_scope', 'all')
                // visible only if user's ID is in the list
                ->orWhere(function ($x) use ($uid) {
                    $x->where('customer_scope', 'specific')
                        ->whereRaw(
                            "FIND_IN_SET(?, REPLACE(REPLACE(scope_customer_id, ' ', ''), '|', ','))",
                            [$uid]
                        );
                });
            })
            ->get();


        // dd($eligibleCoupons);

        return view('v2.my-coupons', compact('page', 'eligibleCoupons'));
    }

    public function my_used_coupons(Request $request)
    {
        $page = 'my-used-coupons';

    $request->session()->forget('redirect_after_login');

    if (!Auth::check()) {
        return redirect()->route('login', ['redirect' => $request->fullUrl()]);
    }

    $uid = Auth::id();

    $usedCoupons = CouponCart::with('coupon')
        ->where('customer_id', $uid)
        ->whereNotNull('sales_header_id')

        // only show coupons from PAID transactions
        ->whereExists(function ($q) {
            $q->select(DB::raw(1))
                ->from('ecommerce_sales_headers as h')
                ->whereColumn('h.id', 'coupon_cart.sales_header_id')
                ->where('h.payment_status', 'PAID');
        })

        // hide fake/empty coupon rows
        ->where('coupon_id', '>', 0)
        ->whereNotNull('coupon_code')
        ->where('coupon_code', '!=', '')

        // only show coupons that were really used
        ->where('total_usage', '>', 0)

        // make sure coupon record exists
        ->whereHas('coupon')

        ->latest('created_at')
        ->get();

        return view('v2.my-used-coupons', compact('page', 'usedCoupons'));
    }

    public function my_cart(Request $request)
    {
        $page = 'my-cart';
        
        if (!Auth::check()) {
            return redirect()->route('login', ['redirect' => $request->fullUrl()]);
        }

        if (Auth::check() && Auth()->user()->role_id != 6) {
            return redirect()->route('my-account')->with('error', 'You are not allowed to access this page. Please contact support for assistance.');
        }

        return view('v2.my-cart', compact('page'));
    }

    public function order_history(Request $request)
    {
        if (!Auth::check()) {
    return redirect()->route('login', ['redirect' => $request->fullUrl()]);
}

if (Auth::check() && Auth()->user()->role_id != 6) {
    return redirect()->route('my-account')
        ->with('error', 'You are not allowed to access this page. Please contact support for assistance.');
}

$page = 'order-history';

$sales = SalesHeader::where('user_id', Auth::id())
    ->where('is_sub', 0)
    ->with([
        'couponUsed',
        'items.product.photos',
        'payments' => function ($query) {
            $query->where('status', 'PAID');
        },
        'deliveryStatus' => function ($query) {
            $query->orderBy('created_at', 'asc');
        },
        'subHeaders' => function ($query) {
            $query->with(['deliveryStatus']);
        }
    ])
    ->orderBy('created_at', 'desc')
    ->paginate(10)
    ->withQueryString();

        return view('v2.order-history', compact('page', 'sales'));
    }

    public function change_password(Request $request)
    {
        $page = 'change-password';

        if (!Auth::check()) {
            return redirect()->route('login', ['redirect' => $request->fullUrl()]);
        }

        return view('v2.change-password', compact('page'));
    }

    public function carrers()
    {
        return view('v2.careers');
    }

    public function privacyPolicy()
    {
        return view('v2.privacy-policy');
    }

    public function termsOfService()
    {
        return view('v2.terms-of-use');
    }


    public function blogs()
    {
        $page = Page::where('slug', 'blogs')->first();

        if (!$page) {
            abort(404);
        }

        return view('v2.page', compact('page'));

        $featuredArticle = Article::with('category')
                                ->where('is_featured', 1)
                                ->where('category_id', '>', 0)
                                ->where('status', 'Published')
                                ->latest()
                                ->first();
        $featuredArticle->image_url = empty($featuredArticle->image_url) ? $featuredArticle->thumbnail_url : $featuredArticle->image_url;

        $categories = ArticleCategory::get();
        $blogs = Article::with('category')
                        ->where('is_blog', 1)
                        ->where('status', 'Published')
                        ->where('category_id', '>', 0)
                        ->latest()
                        ->paginate(4);
        return view('v2.blogs', compact('featuredArticle', 'categories', 'blogs'));
    }

    public function blogCategory()
    {
        $featuredArticle = Article::with('category')
                                ->where('is_featured', 1)
                                ->where('category_id', '>', 0)
                                ->where('status', 'Published')
                                ->latest()
                                ->first();
        $featuredArticle->image_url = empty($featuredArticle->image_url) ? $featuredArticle->thumbnail_url : $featuredArticle->image_url;

        $categories = ArticleCategory::get();

        $category = ArticleCategory::where('slug', request()->category)->first();

        if (!$category) {
            abort(404);
        }

        $blogs = Article::with('category')
                        ->where('category_id', $category->id)
                        ->where('is_blog', 1)
                        ->where('status', 'Published')
                        ->where('category_id', '>', 0)
                        ->latest()
                        ->paginate(4);
        return view('v2.blogs-category', compact('featuredArticle', 'categories', 'blogs', 'category'));
    }

    public function article($category, $slug)
    {
        $article = Article::with('category')
            ->where('slug', $slug)
            ->where('status', 'Published')
            ->firstOrFail();

        // Get next article (newer)
        $next = Article::where('status', 'Published')
            ->where('id', '>', $article->id)
            ->orderBy('id', 'asc')
            ->first();

        // Get previous article (older)
        $previous = Article::where('status', 'Published')
            ->where('id', '<', $article->id)
            ->orderBy('id', 'desc')
            ->first();

        $relatedNews = Article::with('category')
            ->where('category_id', $article->category_id)
            ->where('status', 'Published')
            ->where('id', '!=', $article->id)
            ->latest()
            ->limit(4)
            ->get();

        return view('v2.article', compact('category', 'slug', 'article', 'next', 'previous', 'relatedNews'));
    }

    public function userLogout(Request $request)
    {
        $request->session()->forget('redirect_after_login');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Auth::logout();

        return redirect()->route('home');
    }

    public function signupStore(Request $request)
    {
        try {
            $validated = $request->validate([
                'email' => 'required|email:rfc,dns|unique:users,email',
                'password' => 'required|confirmed|min:6',
                'account_type' => 'required|in:individual,organization',
                'first_name' => [
                    'required_if:account_type,individual',
                    'nullable',
                    'regex:/^[A-Za-z\s\-]+$/'
                ],
                'last_name' => [
                    'required_if:account_type,individual',
                    'nullable',
                    'regex:/^[A-Za-z\s\-]+$/'
                ],
                'birth_date' => 'nullable|date',
                'org_name' => [
                    'required_if:account_type,organization',
                    'nullable',
                    'regex:/^[A-Za-z\s\-]+$/'
                ],
                'country' => 'required|string',
                'address_street' => 'required_if:country,Philippines|nullable|string',
                'address_city' => 'required_if:country,Philippines|nullable|string',
                'address_municipality' => 'required_if:country,Philippines|nullable|string',
                'address_region' => 'required_if:country,Philippines|nullable|string',
                'address_brgy' => 'required_if:country,Philippines|nullable|string',
                'international_address' => 'nullable|required_unless:country,Philippines|nullable|string',
                'mobile' => [
                    'required',
                    'regex:/^(09|\+639)\d{9}$/'
                ],
            ], [
                'contact_mobile.regex' => 'The mobile number must start with 09 or +639 and be followed by 9 digits.',
            ]);

            if ($request->has('country') && $request->input('country') == 'Philippines') {
                $request['international_address'] = null;
            }

            if ($request->has('country') && $request->input('country') != 'Philippines') {
                $request['address_street'] = null;
                $request['address_city'] = null;
                $request['address_municipality'] = null;
                $request['address_region'] = null;
                $request['address_brgy'] = null;
            }
        
            if ($request->account_type == 'organization') {
                $user = User::create([
                    'name' => $request->org_name,
                    'firstname' => $request->org_name,
                    'lastname' => $request->org_name,
                    'password' => Hash::make($request->password),
                    'email' => $request->email,
                    'valid_email' => $request->email ?? null,
                    'organization' => $request->org_name ?? $request->organization,
                    'address_street' => $request->address_street,
                    'address_municipality' => $request->address_municipality,
                    'country' => $request->country,
                    'address_city' => $request->address_city,
                    'address_region' => $request->address_region,
                    'address_brgy' => $request->address_brgy,
                    'international_address' => $request->international_address,
                    'contact_person' => $request->contact_person,
                    'contact_tel' => $request->tel,
                    'contact_mobile' => $request->mobile,
                    'contact_fax' => $request->fax,
                    'registration_source' => 'web',
                    'agent_code' => $request->agent_code,
                    'remember_token' => Str::random(10),
                    'is_active' => 1,
                    'is_org' => $request->input('account_type') === 'organization' ? 1 : 0,
                    'is_subscribe' => $request->is_subscribe ?? 0,
                    'role_id' => 6
                ]);
            } elseif ($request->account_type == 'individual') {
                $user = User::create([
                    'name' => $request->first_name . ' ' . $request->last_name,
                    'firstname' => $request->first_name,
                    'lastname' => $request->last_name,
                    'password' => Hash::make($request->password),
                    'email' => $request->email,
                    'valid_email' => $request->email ?? null,
                    'birthday' => $request->birth_date,
                    'country' => $request->country,
                    'address_street' => $request->address_street,
                    'address_municipality' => $request->address_municipality,
                    'address_city' => $request->address_city,
                    'address_region' => $request->address_region,
                    'address_brgy' => $request->address_brgy,
                    'international_address' => $request->international_address,
                    'contact_person' => null,
                    'organization' => null,
                    'contact_tel' => $request->tel,
                    'contact_mobile' => $request->mobile,
                    'contact_fax' => $request->fax,
                    'registration_source' => 'web',
                    'agent_code' => $request->agent_code,
                    'remember_token' => Str::random(10),
                    'is_active' => 1,
                    'is_subscribe' => $request->is_subscribe ?? 0,
                    'role_id' => 6
                ]);
            }

            Auth::login($user);

            app(AuditTrail::class)->record(
                'customer_account_created',
                'created a customer account',
                [
                    'subject_type' => User::class,
                    'subject_id' => (string) $user->id,
                    'reference' => (string) $user->id,
                ]
            );
            
            try {
                Mail::to($user->email)->send(new WelcomeEmail($user));
                if ($user->contact_mobile) {
                    $sms = new Sms();
                    $sms->send_sms($user->contact_mobile, 'welcome', $user);
                }
            } catch (\Exception $th) {
                //throw $th;
            }

            $redirectTo = $request->input('redirect') ?? route('my-account');
            return redirect()->intended($redirectTo)->with('success', 'Account created successfully! Welcome to our website! Please check your email inbox or spam folder for the welcome email.');
        } catch (\Throwable $th) {
            throw $th;
        }

    }

    public function savePersonalInformation(Request $request)
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'organization' => [
                'required_if:account_type,organization',
                'nullable',
                'regex:/^[A-Za-z\s\-]+$/'
            ],
            'firstname' => [
                'required_if:account_type,individual',
                'regex:/^[A-Za-z\s\-]+$/'
            ],
            'lastname' => [
                'required_if:account_type,individual',
                'regex:/^[A-Za-z\s\-]+$/'
            ],
            'birthday' => 'nullable|date',
            'contact_mobile' => [
                'required',
                'regex:/^(09|\+639)\d{9}$/'
            ],
            'email' => 'required|email:rfc,dns|max:191|unique:users,email,' . Auth::id(), 
        ], [
            'contact_mobile.regex' => 'The mobile number must start with 09 or +639 and be followed by 9 digits.',
        ]);

        $user = Auth::user();
        if ($request->account_type == 'organization') {
            $validated['name'] = $request->organization;
        } elseif ($request->account_type == 'individual') {
            $validated['name'] = $request->firstname . ' ' . $request->lastname;
        }
        $user->update($validated);

        app(AuditTrail::class)->record(
            'customer_profile_updated',
            'updated personal account information',
            [
                'subject_type' => User::class,
                'subject_id' => (string) $user->id,
                'reference' => (string) $user->id,
            ]
        );

        return redirect(route('my-account'))->with('success', 'Personal information updated successfully!');
    }

    public function saveDeliveryAddress(Request $request)
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        if ($request->has('country') && $request->input('country') == 'Philippines') {
            $request['international_address'] = null;
        }

        if ($request->has('country') && $request->input('country') != 'Philippines') {
            $request['address_street'] = null;
            $request['address_city'] = null;
            $request['address_municipality'] = null;
            $request['address_region'] = null;
            $request['address_brgy'] = null;
        }

        $validated = $request->validate([
            'country' => 'required|string',
            'international_address' => 'required_unless:country,Philippines|nullable|string',
            'address_street' => 'required_if:country,Philippines|nullable|string',
            'address_municipality' => 'required_if:country,Philippines|nullable|string',
            'address_city' => 'required_if:country,Philippines|nullable|string',
            'address_brgy' => 'required_if:country,Philippines|nullable|string',
            'address_region' => 'required_if:country,Philippines|nullable|string',
        ]);

        $user = Auth::user();
        $user->update($validated);

        app(AuditTrail::class)->record(
            'customer_address_updated',
            'updated delivery address',
            [
                'subject_type' => User::class,
                'subject_id' => (string) $user->id,
                'reference' => (string) $user->id,
            ]
        );

        return redirect(route('my-account'))->with('success', 'Delivery address updated successfully!');
    }

    public function signupValidateFields(Request $request)
    {
        $step = $request->input('step');

        $rules = [];

        switch ($step) {
            case 1:
                $rules = [
                    'email' => 'required|email:rfc,dns|max:191|unique:users,email',
                    'password' => 'required|min:6|confirmed',
                ];
                break;

            case 2:
                $rules = [
                    'account_type' => 'required|in:individual,organization',
                ];
                break;

            case 3:
                $rules = $request->input('account_type') === 'individual'
                    ? [
                        'first_name' => [
                            'required',
                            'string',
                            'regex:/^[A-Za-z\s\-]+$/'
                        ],
                        'last_name' => [
                            'required',
                            'string',
                            'regex:/^[A-Za-z\s\-]+$/'
                        ],
                        'birth_date' => 'nullable|date',
                        'country' => 'required|string',
                        'address_street' => 'required_if:country,Philippines|string',
                        'address_city' => 'required_if:country,Philippines|string',
                        'address_municipality' => 'required_if:country,Philippines|string',
                        'address_region' => 'required_if:country,Philippines|string',
                        'address_brgy' => 'required_if:country,Philippines|string',
                        'international_address' => 'required_unless:country,Philippines|string',
                    ]
                    : [
                        'country' => 'required|string',
                        'org_name' => [
                            'required',
                            'string',
                            'regex:/^[A-Za-z\s\-]+$/'
                        ],
                        'contact_person' => [
                            'required',
                            'string',
                            'regex:/^[A-Za-z\s\-]+$/'
                        ],
                        'address_street' => 'required_if:country,Philippines|string',
                        'address_city' => 'required_if:country,Philippines|string',
                        'address_municipality' => 'required_if:country,Philippines|string',
                        'address_region' => 'required_if:country,Philippines|string',
                        'address_brgy' => 'required_if:country,Philippines|string',
                        'international_address' => 'required_unless:country,Philippines|string',
                    ];
                break;

            case 4:
                $rules = [
                    'mobile' => [
                        'required',
                        'regex:/^(09|\+639)\d{9}$/'
                    ]
                ];
                break;
        }

        $validator = Validator::make($request->all(), $rules, [
            'contact_mobile.regex' => 'The mobile number must start with 09 or +639 and be followed by 9 digits.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }


        return response()->json(['success' => true]);
    }

    public function articleLoadMore(ArticlePaginationRequest $request)
    {
        $page = (int) $request->input('page', 1);
        $limit = (int) $request->input('limit', 4);

        $articles = Article::with('category')
            ->where('is_blog', 1)
            ->where('status', 'Published')
            ->where('category_id', '>', 0)
            ->latest()
            ->paginate($limit, ['*'], 'page', $page);

        $html = view('v2.partials.articles', compact('articles'))->render();

        return response()->json([
            'html' => $html,
            'hasMore' => $articles->hasMorePages()
        ]);
    }

    public function articleCategoryLoadMore(ArticlePaginationRequest $request)
    {
        $validated = $request->validate([
            'category' => ['required', 'string'],
        ]);

        $page = (int) $request->input('page', 1);
        $limit = (int) $request->input('limit', 4);
        $category = ArticleCategory::where('slug', $validated['category'])->firstOrFail();

        $articles = Article::with('category')
            ->where('category_id', $category->id)
            ->where('is_blog', 1)
            ->where('status', 'Published')
            ->where('category_id', '>', 0)
            ->latest()
            ->paginate($limit, ['*'], 'page', $page);

        $html = view('v2.partials.articles', compact('articles'))->render();

        return response()->json([
            'html' => $html,
            'hasMore' => $articles->hasMorePages()
        ]);
    }

    public function page($slug)
    {
        $page = Page::with('album.banners')->where('slug', $slug)->first();

        if (!$page) {
            abort(404);
        }

        if ($page->status == 'PRIVATE') {
            if (!Auth::check() || (Auth::check() && Auth()->user()->user_type == 'customer')) {
                abort(404);
            }
        }

        $albums = Album::with('banners')->where('name', 'Home Banner')->first();

        return view('v2.page', compact('page', 'albums'));
    }
}
