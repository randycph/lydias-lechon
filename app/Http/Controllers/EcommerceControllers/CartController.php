<?php

namespace App\Http\Controllers\EcommerceControllers;

use App\Services\AuditTrail;

use App\EcommerceModel\Cart;
use App\Mail\SalesCompleted;
use App\Mail\SalesCompletedAdmin;
use App\Mail\SalesCompletedRegistered;
use Illuminate\Support\Facades\Mail;
use App\EcommerceModel\SalesPayment;
use App\EcommerceModel\Branch;
use App\EcommerceModel\Coupon;
use App\EcommerceModel\CouponCart;
use App\EcommerceModel\CouponSale;
use App\EcommerceModel\SalesHeader;
use App\EcommerceModel\SalesDetail;
use App\Helpers\Webfocus\Setting;
use App\Models\Product;
use App\Models\Deliverablecities;
use App\Models\User;
use App\Models\Sms;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Models\Page;
use Illuminate\Support\Facades\Auth;
use App\EcommerceModel\GiftCertificate;
use App\Jobs\SendSmsJob;
use App\Models\ProductDeliveryAddress;
use App\Models\Setting as ModelsSetting;
use Redirect;
use DateTime;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Fluent;

use App\Services\DeliveryService;
use App\Services\CouponService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\CartService;
use App\Services\ProcessingService;
use App\Services\SalesCalculator;
use App\Services\SalesValidationService;
use App\Services\SendNotification;

class CartController extends Controller
{

    public function index()
    {
        //
    }

    public function check_dateneeded(Request $request)
    {
        $rem = 0;
        $err = '';

        $x = explode(" - ", $request->dateneeded);

        $tym24 = date("H:i", strtotime($x[1]));


        //check if has cochinillo during holiday season
        $products_to_be_disabled = [165,166];
        $dates_to_be_disabled_for_products = ['2022-12-24','2022-12-25','2022-12-31'];
        $has_disabled_product=0;
        $has_disabled_date=0;
        if(in_array($x[0], $dates_to_be_disabled_for_products)){
            $has_disabled_date=1;
        }


        
        $disabled_order_dates = explode(",",Setting::info()->disable_pickup_dates);
        $disabled_delivery_dates = explode(",",Setting::info()->disable_delivery_dates);

        if(Setting::info()->disable_delivery == 1 && $request->delt == 'd2d' && in_array($x[0], $disabled_delivery_dates)){
            $rem = 1;  
            $err = Setting::info()->order_message;  
        }

        if(Setting::info()->disable_order == 1 && $request->delt == 'storepickup' && in_array($x[0], $disabled_order_dates)){
            $rem = 1;  
            $err = Setting::info()->order_message;  
        }

        //test
        // $rem = 1;
        // return response()->json([
        //     'err' => $request->dateneeded." xx ".$request->delt." xx ".$x[0],
        //     'remark' => $rem
        // ]);
        //endtest


        //check if time is between the operation time
        $current_time = $x[1];
        $open = "04:59";
        $close = "21:01";
        $date1 = new DateTime($tym24);
        $date2 = new DateTime($open);
        $date3 = new DateTime($close);
        if ($date1 > $date2 && $date1 < $date3){

        }
        else{
            $rem = 1;
            $err .= "<li>The time you've selected (".$x[1].") is beyond our operation time which is between 5AM - 9PM.</li>";
        }

        //check if time is more than 48 hrs
        $date = strtotime($x[0]." ".$x[1]);
        
        $hr_processing = Setting::info()->minimum_processing_hours;
        $sec_processing = $hr_processing  * 3600;

        $hr_processing_misc = Setting::info()->minimum_processing_hours_misc;
        $sec_processing_misc = $hr_processing_misc  * 3600;

        // check if cart has lechon baka
        $is_baka = 0;
        $is_misc = 0;
        if (auth()->guest()) {            
            $carts = collect(session('cart', []));
        } else {          
            $carts = Cart::where('user_id',Auth::id())->get();
        }
        foreach($carts as $cart){
            $cart_product = Product::whereId($cart->product_id)->first();
            if($cart->product_id == '42'){
                $is_baka = 1;
            }
            if($cart_product->is_misc == 0){
                $is_misc = 1;
            }

            if(in_array($cart->product_id, $products_to_be_disabled)){
                $has_disabled_product++;
            }
        }
        if($is_baka == 1){
            if($date < time() + 259200) {
                $rem = 1;
                $err .= "<li>The date and time you've selected (".$request->dateneeded.") is less than 72 hours from now. Our standard processing time for lechon baka is atleast 72 hours. However, you can still proceed with your order by contacting our store directly at our Call Hotline tab.</li>";
            } 
        }else{
            if($is_misc == 1){
                if($date < time() + $sec_processing) {
                    $rem = 1;
                    $err .= "<li>The date and time you've selected (".$request->dateneeded.") is less than ".$hr_processing." hours from now. Our standard processing time is atleast ".$hr_processing." hours. However, you can still proceed with your order by contacting our store directly at our Call Hotline tab.</li>";
                } 
            }
            else{
                if($date < time() + $sec_processing_misc) {
                    $rem = 1;
                    $err .= "<li>The date and time you've selected (".$request->dateneeded.") is less than ".$hr_processing_misc." hours from now. Our standard processing time is atleast ".$hr_processing_misc." hours. However, you can still proceed with your order by contacting our store directly at our Call Hotline tab.</li>";
                } 
            }
        }


        if($has_disabled_product == 1 && $has_disabled_date == 1){
            $rem = 1;
            $err .= "<li>To our Valued Customer,<br>
                        Happy Holidays! <br>
                        Due to Influx of orders for December 24-25 & December 31, 2022, we regret to inform you that our order of <b>Cochinillo</b> items is already Fully Booked. We are sorry for the inconvenience.<br>
                        You may update your order by clicking <a href='".route('cart.front.show')."'>here</a> or you may instead pick up your orders in our Lydia's Branches near you. Our staff will be more than happy to assist you.
                        We hope for your kind understanding.</li>";
        }




        return response()->json([
            'err' => $err,
            'remark' => $rem
        ]);

    }

    public function create()
    {
        //
    }

    public function store_old(Request $request)
    {
        $product = explode("|", $request->item);
        $paella = (isset($request->paella)) ? $request->paella_price : 0;

        if (auth()->check()) {
            $cart = Cart::where('product_id', $product[0])
                ->where('user_id', Auth::id())
                ->first();

            if (!empty($cart)) {
                $newQty = $cart->qty + $request->input('qty'.$request->loop_number);
                $cart->update([
                    'qty' => $newQty,
                    'price' => $product[1],
                    'paella_price' => $paella
                ]);
            } else {
                Cart::create([
                    'product_id' => $product[0],
                    'user_id' => Auth::id(),
                    'qty' => $request->input('qty'.$request->loop_number),
                    'price' => $product[1],
                    'paella_price' => $paella
                ]);
            }
        }else{
            $cart = session('cart', []);
            $not_exist = true;

            foreach ($cart as $key => $order) {
                if ($order->product_id == $request->product_id) {
                    $cart[$key]->qty = $request->input('qty'.$request->loop_number);
                    $cart[$key]->price = $product[1];
                    $cart[$key]->paella_price = $paella;

                    $not_exist = false;
                    break;
                }
            }

            if ($not_exist) {
                $order = new Cart();
                $order->product_id = $product[0];
                $order->qty = $request->input('qty'.$request->loop_number);
                $order->price = $product[1];
                $order->paella_price = $paella;

                array_push($cart, $order);
            }

            session(['cart' => $cart]);
        }
        if($request->is_checkout == 1)
            return redirect()->route('cart.front.show');
        else
            return back()->with('product_added', 'New Product has been added on your cart!');
    }

    public function updateQty(Request $request)
    {
        $product = Product::with('photos')->whereId($request->ac_item)->first();
        $mainProduct = $product;
        $photos = $product->photos()->where('is_primary', 1)->first();
        $photo = !empty($photos) ? asset('storage/products/'.$photos->path ) : '';
        $paella_cost = ($request->ac_paella == '1' ? ($product->paella_price) : 0);
        if (auth()->check()) {
            $cart = Cart::where('product_id', $request->ac_item)->where('paella', $request->ac_paella == '1')
                ->where('user_id', Auth::id())
                ->first();

            if (!empty($cart)) {
                $cart->update([
                    'qty' => $request->ac_qty,
                    'price' => $product->price,
                    'paella_price' => $paella_cost,
                ]);
            } else {
                Cart::create([
                    'product_id' => $request->ac_item,
                    'user_id' => Auth::id(),
                    'qty' => $request->ac_qty,
                    'price' => $mainProduct->price,
                    'paella_price' => $paella_cost,
                    'paella' => $request->ac_paella == '1',
                    'photo' => $photo,
                    'product' => $mainProduct,
                ]);
            }


            //misc items
            for($x =1; $x<=$request->misc_cntr;$x++){
                if($request->has('misc_id'.$x)){

                    $miscProduct = Product::whereId($request->input('misc_id'.$x))->first();
                    $cart = Cart::where('product_id', $request->input('misc_id'.$x))
                        ->where('user_id', Auth::id())
                        ->first();

                    if (!empty($cart)) {
                        $newQty = $request->input('misc_qty'.$x);
                        $save = $cart->update([
                            'qty' => $newQty,
                            'price' => $miscProduct->price
                        ]);
                    } else {
                        $save = Cart::create([
                            'product_id' => $request->input('misc_id'.$x),
                            'user_id' => Auth::id(),
                            'qty' => $request->input('misc_qty'.$x),
                            'price' => $miscProduct->price,
                            'photo' => $photo,
                            'product' => $miscProduct,
                            'paella_price' => 0
                        ]);
                    }

                }
            }


        } else {
            $cart = session('cart', []);
            $not_exist = true;

            foreach ($cart as $key => $order) {
                if (
                    $order->product_id == $request->ac_item &&
                    $order->paella == ($request->ac_paella == '1')
                ) {
                    $cart[$key]->qty = $request->ac_qty;
                    $cart[$key]->price = $product->price;
                    $cart[$key]->paella_price = $paella_cost;
                    $cart[$key]->photo = $photo;
                    $cart[$key]->product = $product;
                    $cart[$key]->paella = $request->ac_paella == '1';

                    $not_exist = false;
                    break;
                }
            }

            if ($not_exist) {
                $order = new Cart();
                $order->product_id = $request->ac_item;
                $order->qty = $request->ac_qty;
                $order->price = $product->price;
                $order->paella_price = $paella_cost;
                $order->photo = $photo;
                $order->product = $product;
                $order->coupon_code = '';
                $order->coupon_amount = '0';
                $order->paella = $request->ac_paella == '1';

                array_push($cart, $order);
            }

            session(['cart' => $cart]);

            //misc items
            for($x =1; $x<=$request->misc_cntr;$x++){
                if($request->has('misc_id'.$x)){

                    $cart = session('cart', []);
                    $not_exist = true;

                    foreach ($cart as $key => $order) {
                        if ($order->product_id == $request->input('misc_id'.$x)) {
                            $cart[$key]->qty = $request->input('misc_qty'.$x);
                            $cart[$key]->price = $product->price;
                            $cart[$key]->paella_price = 0;
                            $cart[$key]->photo = $photo;
                            $cart[$key]->product = $product;
                            $cart[$key]->paella = 0;

                            $not_exist = false;
                            break;
                        }
                    }

                    if ($not_exist) {
                        $order = new Cart();
                        $order->product_id = $request->input('misc_id'.$x);
                        $order->qty = $request->input('misc_qty'.$x);
                        $order->price = $product->price;
                        $order->paella_price = 0;
                        $order->photo = $photo;
                        $order->product = $product;
                        $order->paella = 0;

                        array_push($cart, $order);
                    }

                    session(['cart' => $cart]);
                }

            }

        }

        if($request->action == 'buynow'){
            return response()->json([
                'success' => true,
                'act' => 'buynow',
                'totalItems' => Setting::EcommerceCartTotalItems()
            ]);

        }else{
            return response()->json([
                'success' => true,
                'act' => 'addcart',
                'totalItems' => Setting::EcommerceCartTotalItems()
            ]);
        }
    }

    // public function store(Request $request)
    // {
    //     $product = Product::with('photos')->whereId($request->ac_item)->first();
    //     $photos = $product->photos()->where('is_primary', 1)->first();
    //     $photo = !empty($photos) ? asset('storage/products/'.$photos->path ) : '';
    //     $paella_cost = ($request->ac_paella == '1' ? ($product->paella_price * $request->ac_qty) : 0);
    //     if (auth()->check()) {

    //         $cart = Cart::where('product_id', $request->ac_item)->with('product')
    //             ->where('user_id', Auth::id())
    //             ->first();

    //         if (!empty($cart)) {
    //             $newQty = $cart->qty + $request->ac_qty;
    //             $save = $cart->update([
    //                 'qty' => $newQty,
    //                 'price' => $product->price,
    //                 'paella_price' => $paella_cost
    //             ]);
    //         } else {
    //             $save = Cart::create([
    //                 'product_id' => $request->ac_item,
    //                 'user_id' => Auth::id(),
    //                 'qty' => $request->ac_qty,
    //                 'price' => $product->price,
    //                 'paella_price' => $paella_cost,
    //                 'photo' => $photo,
    //             ]);
    //         }

    //         //misc items
    //         if ($request->has('misc_cntr') && (is_array($request->misc_cntr) && count($request->misc_cntr) > 0)) {
    //             foreach ($request->misc_cntr as $key => $misc) {
    //                 $miscProductId = $misc['misc_id'];
    //                 $miscQty = $misc['misc_qty'];
                    
    //                 $prod = Product::with([
    //                     'photos' => function ($q) {
    //                         $q->limit(1);
    //                     },
    //                 ])->where('id', $miscProductId)->first();
                
    //                 $image = $prod->photos()->first();
    //                 $image = !empty($image) ? asset('storage/products/'.$image->path ) : '';

    //                 $cart = Cart::where('product_id', $miscProductId)
    //                     ->where('user_id', Auth::id())
    //                     ->first();

    //                 if (!empty($cart)) {
    //                     logger($miscQty);
    //                     $save = $cart->update([
    //                         'qty' => $miscQty,
    //                         'price' => $prod->price
    //                     ]);
    //                 } else {
    //                     logger('11111');
    //                     $save = Cart::create([
    //                         'product_id' => $miscProductId,
    //                         'user_id' => Auth::id(),
    //                         'qty' => $miscQty,
    //                         'price' => $prod->price,
    //                         'photo' => $image,
    //                         'paella_price' => 0
    //                     ]);
    //                 }
    //             }
    //         }
    //     } else {
    //         $cart = session('cart', []);
    //         $not_exist = true;

    //         foreach ($cart as $key => $order) {
    //             if ($order->product_id == $request->ac_item) {
    //                 $cart[$key]->qty = $request->ac_qty;
    //                 $cart[$key]->price = $product->price;
    //                 $cart[$key]->paella_price = $paella_cost;
    //                 $cart[$key]->photo = $photo;
    //                 $cart[$key]->product = $product;

    //                 $not_exist = false;
    //                 break;
    //             }
    //         }

    //         if ($not_exist) {
    //             $order = new Cart();
    //             $order->product_id = $request->ac_item;
    //             $order->qty = $request->ac_qty;
    //             $order->price = $product->price;
    //             $order->paella_price = $paella_cost;
    //             $order->photo = $photo;
    //             $order->product = $product;
    //             $order->coupon_code = '';
    //             $order->coupon_amount = '0';

    //             array_push($cart, $order);
    //         }
            
    //         session(['cart' => $cart]);

    //         //misc items
    //         if ($request->has('misc_cntr') && (is_array($request->misc_cntr) && count($request->misc_cntr) > 0)) {
    //             foreach ($request->misc_cntr as $misc) {
    //                 $miscProductId = $misc['misc_id'];
    //                 $miscQty = $misc['misc_qty'];

    //                 $prod = Product::with([
    //                         'photos' => function ($q) {
    //                             $q->limit(1);
    //                         },
    //                     ])->where('id', $miscProductId)->first();
                    
    //                 $image = $prod->photos()->first();
    //                 $image = !empty($image) ? asset('storage/products/'.$image->path ) : '';
            
    //                 $miscExist = false;
            
    //                 foreach ($cart as $key => $order) {
    //                     if ($order->product_id == $miscProductId) {
    //                         $cart[$key]->qty = $miscQty;
    //                         $cart[$key]->price = $prod->price;
    //                         $cart[$key]->paella_price = 0;
    //                         $cart[$key]->photo = $image;
    //                         $cart[$key]->product = $prod;
    //                         $miscExist = true;
    //                         break;
    //                     }
    //                 }
            
    //                 if (!$miscExist) {
    //                     $order = new Cart();
    //                     $order->product_id = $miscProductId;
    //                     $order->qty = $miscQty;
    //                     $order->price = $prod->price;
    //                     $order->paella_price = 0;
    //                     $order->photo = $image;
    //                     $order->product = $prod;
            
    //                     array_push($cart, $order);
    //                 }
    //             }
            
    //             session(['cart' => $cart]);
    //         }
    //     }

    //     if($request->action == 'buynow'){
    //         return response()->json([
    //             'success' => true,
    //             'act' => 'buynow',
    //             'totalItems' => Setting::EcommerceCartTotalItems()
    //         ]);

    //     }else{
    //         return response()->json([
    //             'success' => true,
    //             'act' => 'addcart',
    //             'totalItems' => Setting::EcommerceCartTotalItems()
    //         ]);
    //     }
    // }

    public function store(Request $request)
    {
        $product = Product::with('photos')->whereId($request->ac_item)->first();
        $photos = $product->photos()->where('is_primary', 1)->first();
        $photo = !empty($photos) ? asset('storage/products/'.$photos->path ) : '';
        $paella_cost = ($request->ac_paella == '1' ? ($product->paella_price) : 0);
        $has_paella = $request->ac_paella == '1' ? 1 : 0;

        if (auth()->check()) {

            $cart = Cart::where('product_id', $request->ac_item)->with('product')
                ->where('paella', $has_paella)
                ->where('user_id', Auth::id())
                ->first();

            if ($cart) {
                // Update qty if same product + paella combo already exists
                $cart->update([
                    'qty' => $cart->qty + $request->ac_qty,
                    'price' => $product->price,
                    'paella_price' => $paella_cost,
                ]);
            } else {
                // Otherwise, create new row
                Cart::create([
                    'product_id' => $request->ac_item,
                    'user_id' => Auth::id(),
                    'qty' => $request->ac_qty,
                    'price' => $product->price,
                    'paella_price' => $paella_cost,
                    'photo' => $photo,
                    'paella' => $has_paella,
                ]);
            }

            //misc items
            if ($request->has('misc_cntr') && (is_array($request->misc_cntr) && count($request->misc_cntr) > 0)) {
                foreach ($request->misc_cntr as $key => $misc) {
                    $miscProductId = $misc['misc_id'];
                    $miscQty = $misc['misc_qty'];
                    
                    $prod = Product::with([
                        'photos' => function ($q) {
                            $q->limit(1);
                        },
                    ])->where('id', $miscProductId)->first();
                
                    $image = $prod->photos()->first();
                    $image = !empty($image) ? asset('storage/products/'.$image->path ) : '';

                    $cart = Cart::where('product_id', $miscProductId)
                        ->where('user_id', Auth::id())
                        ->first();

                    if (!empty($cart)) {
                        $save = $cart->update([
                            'qty' => $cart->qty + $miscQty,
                            'price' => $prod->price,
                            'paella' => 0
                        ]);
                    } else {
                        $save = Cart::create([
                            'product_id' => $miscProductId,
                            'user_id' => Auth::id(),
                            'qty' => $miscQty,
                            'price' => $prod->price,
                            'photo' => $image,
                            'paella_price' => 0,
                            'paella' => 0,
                        ]);
                    }
                }
            }
        } else {

            $cart = session('cart', []);
            $not_exist = true;
            $has_paella = $request->ac_paella == '1' ? 1 : 0;

            foreach ($cart as $key => $order) {
                // Compare BOTH product_id AND has_paella flag
                if (
                    $order->product_id == $request->ac_item &&
                    (isset($order->has_paella) ? $order->has_paella : 0) == $has_paella
                ) {
                    // Same product and same paella option → increment qty
                    $cart[$key]->qty += $request->ac_qty;
                    // Optionally update other details
                    $cart[$key]->price = $product->price;
                    $cart[$key]->paella_price = $paella_cost;
                    $cart[$key]->photo = $photo;
                    $cart[$key]->product = $product;
                    $cart[$key]->paella = $has_paella;
                    $not_exist = false;
                    break;
                }
            }

            if ($not_exist) {
                $order = new Cart();
                $order->product_id = $request->ac_item;
                $order->qty = $request->ac_qty;
                $order->price = $product->price;
                $order->paella_price = $paella_cost;
                $order->photo = $photo;
                $order->product = $product;
                $order->has_paella = $has_paella;
                $order->coupon_code = '';
                $order->coupon_amount = '0';
                $order->paella = $has_paella;

                array_push($cart, $order);
            }

            session(['cart' => $cart]);

            //misc items
            if ($request->has('misc_cntr') && (is_array($request->misc_cntr) && count($request->misc_cntr) > 0)) {
                foreach ($request->misc_cntr as $misc) {
                    $miscProductId = $misc['misc_id'];
                    $miscQty = $misc['misc_qty'];

                    $prod = Product::with([
                            'photos' => function ($q) {
                                $q->limit(1);
                            },
                        ])->where('id', $miscProductId)->first();
                    
                    $image = $prod->photos()->first();
                    $image = !empty($image) ? asset('storage/products/'.$image->path ) : '';
            
                    $miscExist = false;
            
                    foreach ($cart as $key => $order) {
                        if ($order->product_id == $miscProductId) {
                            $cart[$key]->qty += $miscQty;
                            $cart[$key]->price = $prod->price;
                            $cart[$key]->paella_price = 0;
                            $cart[$key]->photo = $image;
                            $cart[$key]->product = $prod;
                            $cart[$key]->paella = 0;
                            $miscExist = true;
                            break;
                        }
                    }
            
                    if (!$miscExist) {
                        $order = new Cart();
                        $order->product_id = $miscProductId;
                        $order->qty += $miscQty;
                        $order->price = $prod->price;
                        $order->paella_price = 0;
                        $order->photo = $image;
                        $order->product = $prod;
                        $order->paella = 0;
            
                        array_push($cart, $order);
                    }
                }
            
                session(['cart' => $cart]);
            }
        }

        if($request->action == 'buynow'){
            return response()->json([
                'success' => true,
                'act' => 'buynow',
                'totalItems' => Setting::EcommerceCartTotalItems()
            ]);

        }else{
            return response()->json([
                'success' => true,
                'act' => 'addcart',
                'totalItems' => Setting::EcommerceCartTotalItems()
            ]);
        }
    }


    public function getTotalItems(){

    }

    public function view()
    {
        if (auth()->check()) {
            $cart = Cart::where('user_id',Auth::id())->get();
            $totalProducts = $cart->count();
        } else {
            $cart = session('cart', []);
            $totalProducts = count(session('cart', []));
        }

        $page = new Page();
        $page->name = 'Cart';

        return view('theme.'.config('app.frontend_template').'.ecommerce.cart.cart', compact('cart', 'totalProducts','page'));
    }

    public function show($id)
    {
        //
    }

    public function edit($id)
    {
        //
    }

    public function update(Request $request, $id)
    {
        //
    }

    public function destroy($id)
    {
        //
    }

    public function remove_product(Request $request)
    {
        if (auth()->check()) {
            $delete = app(AuditTrail::class)->deleteWhere(Cart::whereId($request->product_remove_id));
        } else {
            $cart = session('cart', []);
            $index = (int) $request->product_remove_id;
            if (isset($cart[$index])) {
                unset($cart[$index]);
            }
            session(['cart' => $cart]);
        }

        return back();
    }

    public function batch_update(Request $request)
    {
        if (auth()->check()) {
            if (Cart::where('user_id', auth()->id())->count() == 0) {
                return redirect()->route('product.front.list');
            }

            // for ($x = 1; $x <= $request->total_products; $x++) {
            //     Cart::whereId($request->record_id[$x])->where('user_id', auth()->id())->update([
            //         'qty' => $request->quantity[$x]
            //     ]);
            // }

            foreach ($request->record_id as $index => $recordId) {
                app(AuditTrail::class)->updateWhere(
                    Cart::whereId($recordId)->where('user_id', auth()->id()),
                    [
                        'qty' => $request->quantity[$index] ?? 1,
                    ]);
            }

            return redirect()->route('checkout');
        } else {
            $cart = session('cart', []);

            for ($x = 1; $x <= $request->total_products; $x++) {
                foreach ($cart as $key => $order) {
                    if ($order->product_id == $request->record_id[$x]) {
                        $cart[$key]->qty = $request->quantity[$x];
                        break;
                    }
                }
            }

            session(['cart' => $cart]);

            if($request->customer_type == 1){
                return redirect()->route('cart.front.checkout-as-guest');
            } else {
                return redirect()->route('login');
            }
        }
    }

    private function validateProcessingHours($date, $time, $minimumHours)
    {
        try {
            $requested = Carbon::parse($date . ' ' . $time);
        } catch (\Exception $e) {
            return false;
        }

        $now = Carbon::now();

        return $requested->greaterThanOrEqualTo(
            $now->copy()->addHours($minimumHours)
        );
    }

    private function saveSalesHeader(Request $request, $userId = null)
    {
        return SalesHeader::create([
            'user_id' => $userId,
            'name' => $request->name,
            'email' => $request->email,
            'mobile' => $request->mobile,
            'remarks' => $request->remarks,
            'shipping_type' => $request->shipping_type,
            'delivery_address' => $request->delivery_address,
            'province' => $request->province,
            'city' => $request->city,
            'location' => $request->location,
        ]);
    }

    public function save_sales(
        Request $request,
        CartService $cartService,
        ProcessingService $processingService,
        SalesCalculator $calculator,
        DeliveryService $deliveryService,
        CouponService $couponService,
        NotificationService $notificationService,
        PaymentService $paymentService,
        SalesValidationService $salesValidationService,
        SendNotification $sendNotification
    ) 
    {
        // =============================
        // 1. USER
        // =============================
        $user = auth()->check() ? auth()->user() : null;

        // =============================
        // 2. CART
        // =============================
        $carts = $cartService->getCart($user);
        $setting = \App\Models\Setting::first();
        $minimumOrderMessage = $salesValidationService->minimumOrderMessage($carts, $setting, $request->shipping_type);

        if ($minimumOrderMessage) {
            return response()->json([
                'errors' => ['minimum_order' => [$minimumOrderMessage]],
            ], 422);
        }

        $carts = $cartService->attachBakaService($carts, $user);
        $couponData = json_decode($request->input('coupon_data'), true);
        // $carts = $couponService->applyFreeProducts($carts, $couponData);

        // =============================
        // 3. SETTINGS
        // =============================
        $bakaProduct = Product::find(270);
        $minHours = $processingService->resolveMinHours($carts, $setting);
        $minimum_processing_hours = $setting ? $setting->minimum_processing_hours : 24;
        $minimum_processing_hours_misc = $setting ? $setting->minimum_processing_hours_misc : 12;
        $minimum_processing_hours_baka = $setting ? $setting->minimum_processing_hours_baka : 72;

        $deliveries = json_decode($request->deliveries ?? '[]');

        $editingSalesHeaderId = session()->get('edit_sales_header_id');

        $giftChequeData = $request->filled('gift_cheque')
            ? json_decode($request->gift_cheque, true)
            : null;

        $giftChequeAmount = (float) $request->input('gift_cheque_amount', 0);
        $giftChequeRow = null;

        if (!empty($giftChequeData['code'])) {
            $giftChequeCode = strtoupper(trim($giftChequeData['code']));

            $giftChequeRow = DB::table('gift_certificate')
                ->whereRaw('UPPER(TRIM(code)) = ?', [$giftChequeCode])
                ->whereNull('deleted_at')
                ->where(function ($q) use ($editingSalesHeaderId) {
                    $q->where(function ($q2) {
                        $q2->whereRaw('LOWER(TRIM(status)) = ?', ['unused'])
                        ->whereNull('sales_header_id');
                    });

                    if (!empty($editingSalesHeaderId)) {
                        $q->orWhere(function ($q3) use ($editingSalesHeaderId) {
                            $q3->whereRaw('LOWER(TRIM(status)) = ?', ['used'])
                            ->where('sales_header_id', $editingSalesHeaderId);
                        });
                    }
                })
                ->first();

            if (!$giftChequeRow) {
                return response()->json([
                    'errors' => [
                        'gift_cheque' => ['Gift certificate is invalid or already used.']
                    ]
                ], 422);
            }

            $giftChequeAmount = $giftChequeAmount > 0
                ? min((float) $giftChequeRow->amount, $giftChequeAmount)
                : (float) $giftChequeRow->amount;
        }

        $decodedDeliveries = json_decode($request->deliveries ?? '[]', true);
        $deliveryCount = is_array($decodedDeliveries) ? count($decodedDeliveries) : 0;
        
        
        $coupon_data = json_decode($request->input('coupon_data'), true);

        if (!empty($coupon_data)) {
            foreach ($coupon_data as $coupon) {
                if (!empty($coupon['free_products'])) {
                    foreach ($coupon['free_products'] as $freeProduct) {
                        // Check if already added
                        $alreadyFree = $carts->first(function ($item) use ($freeProduct) {
                        return (bool) data_get($item, 'is_free_product', false) === true
                            && (int) data_get($item, 'product_id') === (int) $freeProduct['id'];
                    });

                        if (!$alreadyFree) {
                            $freeItem = [
                            'id' => 'free_' . $freeProduct['id'],
                            'product_id' => $freeProduct['id'],
                            'name' => $freeProduct['name'],
                            'price' => 0,
                            'qty' => 1,
                            'is_free_product' => true,
                            'coupon_code' => $coupon['code'] ?? null,
                            'paella_price' => 0,
                            'product' => new \Illuminate\Support\Fluent([
                                'id' => $freeProduct['id'],
                                'name' => $freeProduct['name'],
                                'slug' => $freeProduct['slug'] ?? '',
                                'category_id' => $freeProduct['category_id'] ?? null,
                                'uom' => $freeProduct['uom'] ?? '',
                                'size' => $freeProduct['size'] ?? '',
                                'no_of_pax' => $freeProduct['no_of_pax'] ?? '',
                                'price' => 0,
                                'paella_price' => $freeProduct['paella_price'] ?? 0,
                                'photos' => $freeProduct['photos'] ?? [],
                            ]),
                        ];

                        $carts->push(new Fluent($freeItem));
                        }
                    }
                }
            }
        }


        /*
        |--------------------------------------------------------------------------
        | FREE PRODUCT NORMALIZATION FOR MULTIPLE DELIVERY
        |--------------------------------------------------------------------------
        | Free products were already added to $carts with price 0, but in multiple
        | address checkout the DeliveryService reads from the submitted deliveries
        | payload. If the free product order inside deliveries is not marked free,
        | the sub-order SalesDetail can still save the normal product price.
        |
        | Normalize the deliveries payload here so the DeliveryService receives:
        | - is_free_product = true
        | - price / total / gross / net = 0
        | - coupon_code from the coupon that granted the free product
        |--------------------------------------------------------------------------
        */
        $freeProductMap = [];

        if (is_array($coupon_data)) {
            foreach ($coupon_data as $coupon) {
                foreach (($coupon['free_products'] ?? []) as $freeProduct) {
                    $freeProductId = (int) (
                        data_get($freeProduct, 'id')
                        ?? data_get($freeProduct, 'product_id')
                        ?? data_get($freeProduct, 'product.id')
                        ?? 0
                    );

                    if ($freeProductId <= 0) {
                        continue;
                    }

                    $freeProductMap[$freeProductId] = [
                        'id'          => $freeProductId,
                        'coupon_code' => $coupon['code'] ?? $coupon['coupon_code'] ?? null,
                        'name'        => data_get($freeProduct, 'name') ?? data_get($freeProduct, 'product.name'),
                    ];
                }
            }
        }

        $markDeliveryOrderAsFree = function (&$order) use ($freeProductMap) {
            if (!is_array($order) || empty($freeProductMap)) {
                return;
            }

            $productId = (int) (
                data_get($order, 'product_id')
                ?? data_get($order, 'id')
                ?? data_get($order, 'product.id')
                ?? 0
            );

            if ($productId <= 0 || !array_key_exists($productId, $freeProductMap)) {
                return;
            }

            $order['is_free_product'] = true;
            $order['coupon_code'] = $order['coupon_code'] ?? $freeProductMap[$productId]['coupon_code'];
            $order['price'] = 0;
            $order['amount'] = 0;
            $order['subtotal'] = 0;
            $order['total'] = 0;
            $order['gross_amount'] = 0;
            $order['net_amount'] = 0;
            $order['discount_amount'] = 0;
            $order['paella_price'] = 0;

            if (isset($order['product']) && is_array($order['product'])) {
                $order['product']['price'] = 0;
                $order['product']['amount'] = 0;
                $order['product']['paella_price'] = 0;
            }
        };

        if (!empty($freeProductMap) && is_array($decodedDeliveries) && count($decodedDeliveries) > 0) {
            foreach ($decodedDeliveries as &$delivery) {
                if (!is_array($delivery)) {
                    continue;
                }

                foreach (($delivery['orders'] ?? []) as &$order) {
                    $markDeliveryOrderAsFree($order);
                }
                unset($order);
            }
            unset($delivery);

            // Keep request + local decoded object in sync for validation and DeliveryService.
            $request->merge([
                'deliveries' => json_encode($decodedDeliveries),
            ]);

            $deliveries = json_decode($request->deliveries ?? '[]');
        }

        // =============================
        // 4. VALIDATION
        // =============================

        if ($res = $salesValidationService->common($request)) {
            return $res;
        }

        if ($res = $salesValidationService->isPickup($request)) {
            return $res;
        }

        if ($res = $salesValidationService->singleDeliveriesDatetime($request, $processingService, $minHours)) {
            return $res;
        }

        if ($res = $salesValidationService->singleDeliveryLocation($request)) {
            return $res;
        }

        if ($res = $salesValidationService->multiDeliveries($request, $deliveries, $processingService, $minimum_processing_hours, $minimum_processing_hours_misc, $minimum_processing_hours_baka)) {
            return $res;
        }

        if ($res = $salesValidationService->processingTime($request, $processingService, $minHours)) {
            return $res;
        }

        if ($res = $salesValidationService->noAmount($request)) {
            return $res;
        }

        // =============================
        // 5. USER (GUEST)
        // =============================
        if (!$user) {
            $firstName = explode(' ', trim($request->name))[0] ?? 'Guest';
            $lastName = trim(str_replace($firstName, '', trim($request->name))) ?: 'Guest';

            $user = User::create([
                'name' => $request->name,
                'contact_mobile' => $request->mobile,
                'email' => $request->email,
                'valid_email' => $request->email,
                'registration_type' => 'guest',
                'registration_source' => 'Guest',
                'password' => Hash::make(Str::random(10)),
                'firstname' => $firstName,
                'lastname' => $lastName,
                'is_active' => 1,
                'role_id' => 6
            ]);
        }

        $customer_name = $user->name;

        // =============================
        // 6. DELIVERY
        // =============================
        $delivery_fee = 0;

        if ($request->shipping_type == 'pickup') {
            $delivery_type = 'Store Pickup';
            $customer_delivery_address = $request->delivery_branch;
            $outlet = $request->delivery_branch;
        } else {
            $delivery_type = 'Door to door delivery';
            $delivery_fee = $request->delivery_fee ?? 0;
            $customer_delivery_address = $request->delivery_address;
            $outlet = '';
        }

        // =============================
        // 7. BAKA LOGIC
        // =============================
        $bakaQty = 0;
        foreach ($carts as $cart) {
            if ($cart->product_id == 178) {
                $bakaQty = $cart->qty;
                break;
            }
        }

        // =============================
        // 8. TOTALS
        // =============================
        $totalPrice = (float) $request->order_amount + (($bakaProduct?->price ?? 0) * ($bakaQty ?? 0));

        $computedCouponDiscount = 0;

        $couponDataForDiscount = json_decode($request->input('coupon_data', '[]'), true);
        $couponsForDiscount = json_decode($request->input('coupons', '[]'), true);

        if (is_array($couponDataForDiscount)) {
            foreach ($couponDataForDiscount as $coupon) {
                $computedCouponDiscount += (float) (
                    $coupon['discount_used']
                    ?? $coupon['discount_amount']
                    ?? $coupon['discount']
                    ?? $coupon['amount']
                    ?? 0
                );
            }
        }

        if ($computedCouponDiscount <= 0 && is_array($couponsForDiscount)) {
            foreach ($couponsForDiscount as $coupon) {
                if (is_array($coupon)) {
                    $computedCouponDiscount += (float) (
                        $coupon['discount_used']
                        ?? $coupon['discount_amount']
                        ?? $coupon['discount']
                        ?? $coupon['amount']
                        ?? 0
                    );
                }
            }
        }

        $requestDiscount = (float) ($request->discount_amount ?? 0);

        // use the bigger value because sometimes frontend sends discount_amount,
        // sometimes only coupon_data/coupons has the discount value
        $discount = max($requestDiscount, $computedCouponDiscount);

        // prevent over-discount
        $discount = min($discount, $totalPrice + $delivery_fee);

        $netAmount = max(($totalPrice + $delivery_fee) - $discount, 0);

        // =============================
        // 10. EDIT MODE
        // =============================

        if(Carbon::now()->format('H:i') > Setting::info()?->cutoff){
            $forecast_date = date('Y-m-d', strtotime('+1 days'));
        } else {
            $forecast_date = date('Y-m-d');
        }

        if (session()->has('edit_sales_header_id') && !empty(session()->get('edit_sales_header_id'))) {

            $salesHeader = SalesHeader::find(session()->get('edit_sales_header_id'));
            if ($salesHeader && !empty($salesHeader->parent_sales_header_id)) {
                $salesHeader = SalesHeader::find($salesHeader->parent_sales_header_id);
            }

                if (!$salesHeader) {
                    session()->forget('edit_sales_header_id');

                    return response()->json([
                        'error' => 'Sales record not found. Please try again.'
                    ], 404);
                }

                app(AuditTrail::class)->updateTable(
                    DB::table('gift_certificate')->where('sales_header_id', $salesHeader->id),
                    [
                        'status'          => 'Unused',
                        'customer_id'     => null,
                        'sales_header_id' => null,
                        'updated_at'      => now(),
                    ]);

            // DELETE OLD SUB ORDERS FOR MULTIPLE ADDRESS EDIT
            $oldSubOrderIds = SalesHeader::where('parent_sales_header_id', $salesHeader->id)
                ->pluck('id')
                ->toArray();

            if (!empty($oldSubOrderIds)) {
                app(AuditTrail::class)->deleteWhere(SalesDetail::whereIn('sales_header_id', $oldSubOrderIds));
                app(AuditTrail::class)->deleteWhere(CouponCart::whereIn('sales_header_id', $oldSubOrderIds));
                app(AuditTrail::class)->deleteWhere(ProductDeliveryAddress::whereIn('sales_header_id', $oldSubOrderIds));
                app(AuditTrail::class)->deleteWhere(SalesPayment::whereIn('sales_header_id', $oldSubOrderIds));
                app(AuditTrail::class)->deleteWhere(CouponSale::whereIn('sales_header_id', $oldSubOrderIds));

                app(AuditTrail::class)->deleteWhere(SalesHeader::whereIn('id', $oldSubOrderIds));
            }

            // DELETE OLD RELATED
            app(AuditTrail::class)->deleteWhere(SalesDetail::where('sales_header_id', $salesHeader->id));
            app(AuditTrail::class)->deleteWhere(CouponCart::where('sales_header_id', $salesHeader->id));
            app(AuditTrail::class)->deleteWhere(ProductDeliveryAddress::where('sales_header_id', $salesHeader->id));
            app(AuditTrail::class)->deleteWhere(SalesPayment::where('sales_header_id', $salesHeader->id));
            app(AuditTrail::class)->deleteWhere(CouponSale::where('sales_header_id', $salesHeader->id));

            $salesHeader->update([
                'user_id' => $user->id,
                'email' => $request->email,
                'customer_name' => $customer_name,
                'customer_contact_number' => $request->mobile,
                'customer_address' => $customer_delivery_address,
                'customer_delivery_adress' => $customer_delivery_address,
                'city' => $request->city ?? '',
                'province' => $request->province ?? '',
                'barangay' => $request->location ?? '',
                'delivery_type' => $delivery_type,
                'delivery_fee_amount' => $delivery_fee,
                'order_source' => 'Web',
                'delivery_branch' => $delivery_type == 'Door to door delivery' ? 'Tandang Sora Delivery' : '',
                'tax_amount' => 0,
                'gross_amount' => $totalPrice,
                'net_amount' => $netAmount,
                'discount_amount' => $discount,
                'payment_status' => $netAmount <= 0 ? 'PAID' : 'PENDING',
                'delivery_status' => '',
                'status' => 'active',
                'currency' => 'PHP',
                'customer_location' => $request->shipping_type == 'pickup' ? '' : ($request->delivery_address),
                'instruction' => $request->instruction,
                'agent' => $request->agent,
                'contact_person' => $request->name,
                'outlet' => $outlet,
                'origin' => $request->hasCookie('origin') ? Cookie::get('origin') : NULL,
                'forecast_date' => $forecast_date,
                'updated_at' => $salesHeader->created_at,
                'is_multiple_address' => (is_array($deliveries) && count($deliveries) > 0) ? 1 : 0,
                'is_new_order' => 1,
                'has_sub' => (is_array($deliveries) && count($deliveries) > 0) ? 1 : 0,
                'lechon_baka_service' => $request->isBaka == 1 ? $request->lechon_baka_service : 0,
                'has_baka' => $request->isBaka == 1 ? 1 : 0,
            ]);

            session()->forget('edit_sales_header_id');

        } else {
            $salesHeader = $this->createSalesHeaderWithUniqueOrderNumber([
                'customer_name' => $customer_name,
                'customer_contact_number' => $request->mobile,
                'customer_address' => $customer_delivery_address,
                'delivery_type' => $delivery_type,
                'delivery_fee_amount' => $delivery_fee,
                'gross_amount' => $totalPrice,
                'net_amount' => $netAmount,
                'discount_amount' => $discount,
                'currency' => 'PHP',
                'status' => 'active',
                'user_id' => $user->id,
                'email' => $request->email ?? $user->email,
                'customer_delivery_adress' => $customer_delivery_address,
                'city' => $request->city ?? '',
                'province' => $request->province ?? '',
                'barangay' => $request->location ?? '',
                'delivery_tracking_number' => '',
                'order_source' => 'Web',
                'delivery_branch' => $delivery_type == 'Door to door delivery' ? 'Tandang Sora Delivery' : '',
                'tax_amount' => 0,
                'payment_status' => $netAmount <= 0 ? 'PAID' : 'PENDING',
                'delivery_status' => '',
                'customer_location' => $request->shipping_type == 'pickup' ? '' : ($request->delivery_address),
                'instruction' => $request->instruction,
                'agent' => $request->agent,
                'contact_person' => $request->name,
                'outlet' => $outlet,
                'origin' => $request->hasCookie('origin') ? Cookie::get('origin') : NULL,
                'forecast_date' => $forecast_date,
                'is_multiple_address' => (is_array($deliveries) && count($deliveries) > 0) ? 1 : 0,
                'is_new_order' => 1,
                'has_sub' => (is_array($deliveries) && count($deliveries) > 0) ? 1 : 0,
                'lechon_baka_service' => $request->isBaka == 1 ? $request->lechon_baka_service : 0,
                'has_baka' => $request->isBaka == 1 ? 1 : 0,
            ]);
        }

        if ($netAmount <= 0) {
            $salesHeader->isConfirm = 1;
            $salesHeader->confirmed_by = 'Customer';
            $salesHeader->confirmed_on = date('Y-m-d H:i:s');
            $salesHeader->confirm_remarks = 'Auto confirm via Checkout';
            $salesHeader->save();
        }

        /*
|--------------------------------------------------------------------------
| SAVE COUPONS - USAGE LIMIT RULES
|--------------------------------------------------------------------------
| usage_limit    = total paid uses allowed across all customers
| customer_limit = paid uses allowed per customer
|
| Counts PAID orders only. If this order is still PENDING, the usage is saved
| but will only count after the order becomes PAID.
|--------------------------------------------------------------------------
*/

$couponsList = collect(json_decode($request->coupons ?? '[]', true) ?: [])
    ->map(function ($coupon) {
        if (is_array($coupon)) {
            return [
                'code' => strtoupper(trim($coupon['code'] ?? '')),
                'discount_used' => (float) (
                    $coupon['discount_used']
                    ?? $coupon['discount_amount']
                    ?? $coupon['discount']
                    ?? $coupon['amount']
                    ?? 0
                ),
            ];
        }

        return [
            'code' => strtoupper(trim((string) $coupon)),
            'discount_used' => 0,
        ];
    })
    ->filter(fn ($coupon) => !empty($coupon['code']))

    // prevent same coupon duplicated in the same checkout request
    ->unique('code')
    ->values()
    ->all();

if (!empty($couponsList)) {
    foreach ($couponsList as $coupon) {
        $couponRow = Coupon::whereRaw('UPPER(TRIM(coupon_code)) = ?', [$coupon['code']])
            ->where('status', 'ACTIVE')
            ->first();

        if (!$couponRow) {
            continue;
        }

        /*
        |--------------------------------------------------------------------------
        | Total usage limit check - PAID orders only
        |--------------------------------------------------------------------------
        */
        $totalUsageLimit = (int) ($couponRow->usage_limit ?? 0);

        $totalUsed = CouponCart::from('coupon_cart as cc')
            ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
            ->where('cc.coupon_id', $couponRow->id)
            ->where('cc.status', 1)
            ->where('cc.total_usage', '>', 0)
            ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
            ->where('cc.sales_header_id', '<>', $salesHeader->id)
            ->sum('cc.total_usage');

        if ($totalUsageLimit > 0 && $totalUsed >= $totalUsageLimit) {
            $couponRow->update([
                'status' => 'INACTIVE',
            ]);

            return response()->json([
                'errors' => [
                    'coupon' => [
                        "Coupon {$couponRow->coupon_code} has reached its total usage limit."
                    ]
                ]
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Customer usage limit check - PAID orders only
        |--------------------------------------------------------------------------
        */
        $customerUsageLimit = (int) ($couponRow->customer_limit ?? 0);

        $customerUsed = CouponCart::from('coupon_cart as cc')
            ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
            ->where('cc.coupon_id', $couponRow->id)
            ->where('cc.customer_id', $user->id)
            ->where('cc.status', 1)
            ->where('cc.total_usage', '>', 0)
            ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
            ->where('cc.sales_header_id', '<>', $salesHeader->id)
            ->sum('cc.total_usage');

        if ($customerUsageLimit > 0 && $customerUsed >= $customerUsageLimit) {
            return response()->json([
                'errors' => [
                    'coupon' => [
                        "You have already used coupon {$couponRow->coupon_code}."
                    ]
                ]
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Duplicate check is only inside this transaction.
        |--------------------------------------------------------------------------
        */
        $alreadyUsedInThisTransaction = CouponCart::where('sales_header_id', $salesHeader->id)
            ->where(function ($q) use ($couponRow) {
                $q->where('coupon_id', $couponRow->id)
                  ->orWhere('coupon_code', $couponRow->coupon_code);
            })
            ->exists();

        if ($alreadyUsedInThisTransaction) {
            continue;
        }

        CouponCart::create([
            'sales_header_id' => $salesHeader->id,
            'coupon_id'      => $couponRow->id,
            'coupon_code'    => $couponRow->coupon_code,
            'customer_id'    => $user->id,
            'product_id'     => null,
            'total_usage'    => 1,
            'status'         => 1,
            'discount_used'  => (float) ($coupon['discount_used'] ?? 0),
        ]);

        CouponSale::create([
            'sales_header_id' => $salesHeader->id,
            'coupon_id'      => $couponRow->id,
            'coupon_code'    => $couponRow->coupon_code,
            'customer_id'    => $user->id,
            'product_id'     => null,
            'order_status'   => $salesHeader->status ?? 'active',
            'discount_used'  => (float) ($coupon['discount_used'] ?? 0),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Deactivate coupon after this save if PAID usage reaches total limit.
        |--------------------------------------------------------------------------
        */
        $totalUsedAfterSave = CouponCart::from('coupon_cart as cc')
            ->join('ecommerce_sales_headers as h', 'h.id', '=', 'cc.sales_header_id')
            ->where('cc.coupon_id', $couponRow->id)
            ->where('cc.status', 1)
            ->where('cc.total_usage', '>', 0)
            ->whereRaw('LOWER(TRIM(h.payment_status)) = ?', ['paid'])
            ->sum('cc.total_usage');

        if ($totalUsageLimit > 0 && $totalUsedAfterSave >= $totalUsageLimit) {
            $couponRow->update([
                'status' => 'INACTIVE',
            ]);
        }
    }
}

        if ($giftChequeRow && $giftChequeAmount > 0) {
            CouponCart::updateOrCreate(
                [
                    'sales_header_id' => $salesHeader->id,
                    'coupon_code'     => (string) $giftChequeRow->code,
                ],
                [
                    'coupon_id'     => null,
                    'customer_id'   => $user->id,
                    'product_id'    => null,
                    'total_usage'   => 1,
                    'status'        => 1,
                    'discount_used' => (float) $giftChequeAmount,
                ]
            );
        }

        if ($giftChequeRow && $giftChequeAmount > 0) {
            SalesPayment::updateOrCreate(
                [
                    'sales_header_id' => $salesHeader->id,
                    'payment_type'    => 'Gift Cert',
                    'receipt_number'  => $giftChequeRow->code,
                ],
                [
                    'amount'       => (float) $giftChequeAmount,
                    'status'       => $salesHeader->payment_status == 'PAID' ? 'PAID' : 'PENDING',
                    'payment_date' => date('Y-m-d'),
                    'created_by'   => Auth::id() ?? $user->id,
                ]
            );

            app(AuditTrail::class)->updateTable(
                DB::table('gift_certificate')->where('id', $giftChequeRow->id),
                [
                    'status'          => 'Used',
                    'sales_header_id' => $salesHeader->id,
                    'updated_at'      => now(),
                ]);
        }


        if ($giftChequeRow && $giftChequeAmount > 0) {
            CouponSale::updateOrCreate(
                [
                    'customer_id'     => $user->id,
                    'coupon_code'     => (string) $giftChequeRow->code,
                    'sales_header_id' => $salesHeader->id,
                    'product_id'      => null,
                ],
                [
                    'coupon_id'     => null,
                    'discount_used' => (float) $giftChequeAmount,
                ]
            );
        }

        // =============================
        // 11. HANDLE MULTIPLE DELIVERIES
        // =============================

        if ($request->has('deliveries')) {

            if (!is_array($deliveries)) {
                return response()->json([
                    'errors' => ['deliveries' => ['Invalid format']]
                ], 422);
            }

            if ($deliveries && count($deliveries) > 0) {

                if (!$bakaProduct) {
                    $bakaProduct = new Product(['price' => 0]);
                }

                $deliveryService->handleMultipleDeliveries(
                    $deliveries,
                    $salesHeader,
                    $user,
                    $request,
                    $bakaProduct,
                    $bakaQty
                );


                /*
                |------------------------------------------------------------------
                | SAFETY PATCH FOR MULTIPLE ADDRESS SALES SUMMARY
                |------------------------------------------------------------------
                | Some DeliveryService implementations rebuild SalesDetail from the
                | Product model and ignore the submitted order price. This makes the
                | sales summary show the normal price for free products. After the
                | sub-orders are created, force only the free products assigned per
                | delivery address to zero.
                |------------------------------------------------------------------
                */
                if (!empty($freeProductMap) && is_array($decodedDeliveries)) {
                    $subSalesHeaders = SalesHeader::where('parent_sales_header_id', $salesHeader->id)
                        ->orderBy('id')
                        ->get()
                        ->values();

                    foreach ($decodedDeliveries as $deliveryIndex => $deliveryData) {
                        if (!is_array($deliveryData)) {
                            continue;
                        }

                        $freeProductIdsForDelivery = collect($deliveryData['orders'] ?? [])
                            ->filter(function ($order) {
                                return (bool) data_get($order, 'is_free_product', false) === true;
                            })
                            ->map(function ($order) {
                                return (int) (
                                    data_get($order, 'product_id')
                                    ?? data_get($order, 'id')
                                    ?? data_get($order, 'product.id')
                                    ?? 0
                                );
                            })
                            ->filter(fn ($productId) => $productId > 0)
                            ->unique()
                            ->values()
                            ->all();

                        if (empty($freeProductIdsForDelivery)) {
                            continue;
                        }

                        $subSalesHeader = $subSalesHeaders->get($deliveryIndex);

                        if (!$subSalesHeader) {
                            continue;
                        }

                        app(AuditTrail::class)->updateWhere(
                            SalesDetail::where('sales_header_id', $subSalesHeader->id)
                                ->whereIn('product_id', $freeProductIdsForDelivery),
                            [
                                'price'           => 0,
                                'paella_price'    => 0,
                                'tax_amount'      => 0,
                                'discount_amount' => 0,
                                'gross_amount'    => 0,
                                'net_amount'      => 0,
                            ]);

                        $subGrossAmount = (float) SalesDetail::where('sales_header_id', $subSalesHeader->id)
                            ->sum('gross_amount');

                        $subDeliveryFee = (float) ($subSalesHeader->delivery_fee_amount ?? 0);
                        $subDiscount = (float) ($subSalesHeader->discount_amount ?? 0);

                        $subSalesHeader->update([
                            'gross_amount' => $subGrossAmount,
                            'net_amount'   => max(0, ($subGrossAmount + $subDeliveryFee) - $subDiscount),
                        ]);
                    }
                }
            }
        }

        // =============================
        // 12. SALES DETAILS
        // =============================

        $saved_items = '';

        foreach ($carts as $cart) {

            $product = $cart->product;

            if (!$product) {
                continue;
            }

            $isFreeProduct = (bool) data_get($cart, 'is_free_product', false);

            $itemPrice = $isFreeProduct ? 0 : (float) $product->price;

            $itemPaellaPrice = (!$isFreeProduct && (float) ($cart->paella_price ?? 0) > 0)
                ? (float) $product->paella_price
                : 0;

            $gross = ($itemPrice + $itemPaellaPrice) * (float) $cart->qty;

            $tax = $gross > 0 ? $gross - ($gross / 1.12) : 0;

            if (!empty($cart->coupon_code)) {
                
                $ccode = explode("|", $cart->coupon_code);

                foreach ($ccode as $cd) {
                    $code = explode(":", $cd);

                    $coupon = $this->use_coupon($code[0], $salesHeader->id);

                    if (!empty($coupon)) {
                        SalesPayment::create([
                            'sales_header_id' => $salesHeader->id,
                            'payment_type' => 'Gift Cert',
                            'amount' => $code[1] ?? 0,
                            'status' => $salesHeader->payment_status == 'PAID' ? 'PAID' : 'PENDING',
                            'payment_date' => date('Y-m-d'),
                            'receipt_number' => $code[0],
                            'created_by' => Auth::id()
                        ]);
                    }
                }
            }

            SalesDetail::create([
                'sales_header_id' => $salesHeader->id,
                'product_id' => $product->id,
                'product_name' => $product->name . ($itemPaellaPrice > 0 ? ' Boneless with Paella' : ''),
                'product_category' => $product->category_id ?? 0,

                // important: free product price should be zero
                'price' => $itemPrice,

                'cost' => 0,
                'tax_amount' => $tax,
                'promo_id' => 0,
                'promo_description' => '',
                'discount_amount' => $isFreeProduct ? 0 : $discount,

                // important: free product amount should be zero
                'gross_amount' => $gross,
                'net_amount' => $gross,

                'qty' => $cart->qty,
                'paella_qty' => $itemPaellaPrice > 0 ? $cart->qty : 0,
                'uom' => $product->uom ?? '',
                'size' => $product->size ?? '',
                'no_of_pax' => $product->no_of_pax ?? '',
                'paella_price' => $itemPaellaPrice,
                'other_cost' => 0,
                'other_cost_description' => '',
                'created_by' => $user->id,
                'delivery_date' => $request->need_date . ' ' . $request->need_time,
                'has_baka' => $product->id == 178 ? 1 : 0,
                'lechon_baka_service' => $product->id == 178 ? ($bakaQty * ($bakaProduct?->price ?? 0)) : 0,
            ]);

            $saved_items .= $cart->qty . " x " . $product->name . ", ";
        }

        // =============================
        // RECOMPUTE FINAL TOTAL AFTER SAVING COUPONS
        // =============================
        $finalCouponDiscount = (float) CouponCart::where('sales_header_id', $salesHeader->id)
            ->where('status', 1)
            ->sum('discount_used');

        $finalGrossAmount = (float) $salesHeader->gross_amount;
        $finalDeliveryFee = (float) $salesHeader->delivery_fee_amount;

        $finalNetAmount = max(0, ($finalGrossAmount + $finalDeliveryFee) - $finalCouponDiscount);

        $salesHeader->update([
            'discount_amount' => $finalCouponDiscount,
            'net_amount' => $finalNetAmount,
            'payment_status' => $finalNetAmount <= 0 ? 'PAID' : 'PENDING',
        ]);

        $salesHeader->refresh();

        app(AuditTrail::class)->record(
            $editingSalesHeaderId ? 'order_updated' : 'order_placed',
            ($editingSalesHeaderId ? 'updated order #' : 'placed order #') . $salesHeader->order_number,
            [
                'subject_type' => SalesHeader::class,
                'subject_id' => (string) $salesHeader->id,
                'reference' => (string) $salesHeader->order_number,
                'new_values' => json_encode([
                    'gross_amount' => $salesHeader->gross_amount,
                    'discount_amount' => $salesHeader->discount_amount,
                    'delivery_fee_amount' => $salesHeader->delivery_fee_amount,
                    'net_amount' => $salesHeader->net_amount,
                    'payment_status' => $salesHeader->payment_status,
                    'delivery_type' => $salesHeader->delivery_type,
                    'forecast_date' => $salesHeader->forecast_date,
                ], JSON_INVALID_UTF8_SUBSTITUTE),
            ]
        );

        // =============================
        // 13. CLEAR CART
        // =============================
        if (auth()->check()) {
            app(AuditTrail::class)->deleteWhere(Cart::where('user_id', $user->id));
        } else {
            session(['cart' => []]);
        }

        

        // =============================
        // 14. NOTIFICATIONS
        // =============================

        $appliedCoupons = CouponCart::where('sales_header_id', $salesHeader->id)
        ->select('coupon_code', 'discount_used')
        ->get();

    $salesHeader->setAttribute('applied_coupons', $appliedCoupons);
    $salesHeader->setAttribute('email_discount_amount', (float) $salesHeader->discount_amount);
    $salesHeader->setAttribute('email_gross_amount', (float) $salesHeader->gross_amount);
    $salesHeader->setAttribute('email_delivery_fee_amount', (float) $salesHeader->delivery_fee_amount);
    $salesHeader->setAttribute('email_net_amount', (float) $salesHeader->net_amount);

    $sendNotification->process($notificationService, $salesHeader, $user, $request);

        // =============================
        // 15. GENERATE PEYMENT SIGNATURE
        // =============================
        $paymentAmount = (float) $salesHeader->net_amount;

        $payment = $paymentService->generate($salesHeader, $paymentAmount);

        // =============================
        // 16. RESPONSE
        // =============================
        return response()->json([
            'success' => true,
            'sales_header_id' => $salesHeader->id,
            'order_number' => $salesHeader->order_number,
            'customer_contact_number' => $salesHeader->customer_contact_number,
            'customer_name' => $salesHeader->customer_name,
            'amount' => number_format($paymentAmount, 2, '.', ''),
            'signature' => $payment['signature'],
            'saved_items' => rtrim($saved_items, ', '),
        ]);
    }

    public function email_to_branch($salesHeader){
        $branch = Branch::where('name',$salesHeader->outlet)->first();
        if(!empty($branch)){
            if(strlen($branch->email_address) > 2){
                try {
                    $email_act = Mail::to(env($branch->email_address))->send(new SalesCompletedAdmin($salesHeader));
                } catch (\Exception $th) {
                    //throw $th;
                }
            }
        }
        return true;
    }


    public function generate_payment(Request $request){
        $salesHeader = SalesHeader::where('order_number',$request->order)->first();
        $sign = $this->generateSignature('2amqVf04H9','PH00125',$request->order,str_replace(".", "", number_format($request->amount,2,'.','')),'PHP');
        $payment = $this->ipay($salesHeader,$request->amount,$sign);
        $sale_items = '';
        foreach($salesHeader->items as $i){
            $sale_items .= $i->qty." x ".$i->product_name.", ";
        }
        return response()->json([
                'success' => true,
                'order_number' => $request->order,
                'customer_contact_number' => Auth::user()->contact_mobile,
                'amount' => number_format($request->amount,2,'.',''),
                'signature' => $sign,
                'saved_items' => rtrim($sale_items,", ")
            ]);
    }

    public function generate_payment_guest(Request $request){

        $salesHeader = SalesHeader::whereId($request->order)->first();
      
        $sign = $this->generateSignature('2amqVf04H9','PH00125',$request->order,str_replace(".", "", number_format($request->amount,2,'.','')),'PHP');
        $payment = $this->ipay($salesHeader,$request->amount,$sign);
        $sale_items = '';
        foreach($salesHeader->items as $i){
            $sale_items .= $i->qty." x ".$i->product_name.", ";
        }
        return response()->json([
                'success' => true,
                'order_number' => $request->order,
                'customer_contact_number' => $salesHeader->customer_contact_number,
                'amount' => number_format($request->amount,2,'.',''),
                'signature' => $sign,
                'saved_items' => rtrim($sale_items,", ")
            ]);
    }


    public function ipay($salesHeader,$amount,$sign){
        if (auth()->guest()) {
            $user = User::find(9999);
            if (empty($user)) {
                $user = $this->create_guest_account();
            }
        } else {
            $user = auth()->user();
        }

        
        
            $save_payment = SalesPayment::create([
                'sales_header_id' => $salesHeader->id,
                'payment_type' => 'IPAY',
                'payment_date' => date('Y-m-d'),
                'amount' => $amount,
                'status' => 'PENDING',
                'created_by' => $user->id,
                'signature' => $sign,
                'order_number' => $salesHeader->order_number
            ]);

            app(AuditTrail::class)->record(
                'payment_started',
                'started IPAY payment for transaction #' . $salesHeader->order_number,
                [
                    'subject_type' => SalesPayment::class,
                    'subject_id' => (string) $save_payment->id,
                    'reference' => (string) $salesHeader->order_number,
                    'new_values' => json_encode([
                        'payment_type' => 'IPAY',
                        'amount' => $amount,
                        'status' => 'PENDING',
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

        return;
    }

    public function complete_payment(){
        $datestart = date('Y-m-d H:i:s', strtotime('-10 minutes'));
        $dateend = date('Y-m-d H:i:s', strtotime('+1 minutes'));
        $payments = SalesPayment::where('order_number', $_GET['RefNo'])
            ->whereBetween('created_at', [$datestart, $dateend])
            ->get();
        $save_payment = app(AuditTrail::class)->updateWhere(
            SalesPayment::where('order_number', $_GET['RefNo'])->whereBetween('created_at', [$datestart, $dateend]),
            [
            'payment_date' => date('Y-m-d'),
            'remark' => $_GET['Remark'],
            'status' => 'PAID',
            'trans_id' => $_GET['TransId'],
            'err_desc' => $_GET['ErrDesc'],
            'cc_name' => $_GET['cc_name'],
            'cc_no' => $_GET['cc_no'],
            'bank_name' => $_GET['bank_name'],
            'country' => $_GET['country']
        ]);

        if ($save_payment > 0) {
            foreach ($payments as $payment) {
                if ($payment->status === 'PAID') {
                    continue;
                }

                app(AuditTrail::class)->record(
                    'payment_return',
                    'received an IPAY completion return for transaction #' . $payment->order_number,
                    [
                        'actor_id' => null,
                        'actor_name' => 'IPAY return (unverified)',
                        'session_owner_id' => null,
                        'subject_type' => SalesPayment::class,
                        'subject_id' => (string) $payment->id,
                        'reference' => (string) $payment->order_number,
                        'old_values' => json_encode([
                            'amount' => $payment->amount,
                            'status' => $payment->status,
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                        'new_values' => json_encode([
                            'status' => 'PAID',
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );
            }
        }

        return Redirect::to(env('APP_URL')."/order?order_completed=go");
    }

    public function cancel_payment(){
        $datestart = date('Y-m-d H:i:s', strtotime('-10 minutes'));
        $dateend = date('Y-m-d H:i:s', strtotime('+1 minutes'));
        $payments = SalesPayment::where('order_number', $_GET['RefNo'])
            ->whereBetween('created_at', [$datestart, $dateend])
            ->get();
        $save_payment = app(AuditTrail::class)->updateWhere(
            SalesPayment::where('order_number', $_GET['RefNo'])->whereBetween('created_at', [$datestart, $dateend]),
            [
            'payment_date' => date('Y-m-d'),
            'remark' => $_GET['Remark'],
            'status' => 'CANCELLED',
            'trans_id' => $_GET['TransId'],
            'err_desc' => $_GET['ErrDesc']
        ]);

        if ($save_payment > 0) {
            foreach ($payments as $payment) {
                if ($payment->status === 'CANCELLED') {
                    continue;
                }

                app(AuditTrail::class)->record(
                    'payment_return',
                    'received an IPAY cancellation return for transaction #' . $payment->order_number,
                    [
                        'actor_id' => null,
                        'actor_name' => 'IPAY return (unverified)',
                        'session_owner_id' => null,
                        'subject_type' => SalesPayment::class,
                        'subject_id' => (string) $payment->id,
                        'reference' => (string) $payment->order_number,
                        'old_values' => json_encode([
                            'amount' => $payment->amount,
                            'status' => $payment->status,
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                        'new_values' => json_encode([
                            'status' => 'CANCELLED',
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );
            }
        }
        
        return Redirect::to(route('order-history')."?order_cancelled=1&order_no=".$_GET['RefNo']);
    }

    public function generateSignature()
    {
        $stringToHash = implode('',func_get_args());
        return base64_encode(self::_hex2bin(sha1($stringToHash)));
    }


    private function _hex2bin($source)
    {
        $bin = null;
        for ($i=0; $i < strlen($source); $i=$i+2) {
            $bin .= chr(hexdec(substr($source, $i, 2)));
        }
        return $bin;
    }

    public function use_coupon($code,$sales_id){

        $coupon = GiftCertificate::whereCode($code)->whereStatus('Unused')->first();
    
        if(empty($coupon)){
            return false;
        }

        $use_coupon = $coupon->update([
            'status' => 'Used',
            'sales_header_id' => $sales_id
        ]);

        return $coupon;
    }

    public function apply_coupon(Request $request){

        $coupon = GiftCertificate::whereCode($request->coupon)->whereStatus('Unused')->first();
        if(empty($coupon)){
            return back()->with('error','Invalid coupon code!');
        }

        $verify = $this->verifyCouponFromCart($request->coupon);
        if($verify == 1){
            return back()->with('error','Coupon code already used!');
        }

        $total_coupon_discount = 0;
       
        $carts = Cart::where('user_id',Auth::id())->orderBy('coupon_code', 'DESC')->first();
        

        if(empty($carts->coupon_code)){

            $coupons = $request->coupon.":".$coupon->amount;
            $total_coupon_discount = $coupon->amount;

        }else{

            $coupons = $carts->coupon_code."|".$request->coupon.":".$coupon->amount;
            $total_coupon_discount = $this->getCouponTotalAmount($coupons);

        }
        if (auth()->guest()) {            
            session(['coupon_code' => $coupons]); 
            session(['coupon_amount' => $total_coupon_discount]); 
        }
        else{
            $apply_coupon = $carts->update([
                'coupon_code' => $coupons,
                'coupon_amount' => $total_coupon_discount
            ]);
        }

        return back()->with('coupon-success','Successfully applied coupon');
    }

    public function getCouponTotalAmount($data){

        $coupons = explode("|", $data);
        $total = 0;
        foreach($coupons as $coupon){
            if(strlen($coupon)>1){
                $c = explode(":", $coupon);
                $total += $c[1];
            }
        }

        return $total;
    }

    public function verifyCouponFromCart($code){
        $carts = Cart::whereNotNull('coupon_code')->get();
        $rs = 0;
        foreach($carts as $cart){

            $coupons = explode("|", $cart);

            foreach($coupons as $coupon){
                if(strlen($coupon)>1){
                    $c = explode(":", $coupon);
                    if($c[0]==$code){
                        return 1;
                    }
                }
            }

        }

        return 0;
    }

    public function deapply_coupon(Request $request){

        $new_code = '';
        $new_amount = 0;
        $cart = Cart::where('user_id',Auth::id())->whereNotNull('coupon_code')->first();
        $coupons = explode("|", $cart->coupon_code);

        foreach($coupons as $coupon){
            if(strlen($coupon)>1){
                $c = explode(":", $coupon);
                if($c[0]!=$request->coupon_delete){
                    $new_code .= $coupon."|";
                }
            }
        }
        $new_code = rtrim($new_code,"|");
        $new_amount = $this->getCouponTotalAmount($new_code);

        $update = app(AuditTrail::class)->updateWhere(Cart::whereId($cart->id), [
            'coupon_code' => $new_code,
            'coupon_amount' => $new_amount
        ]);

        return back()->with('coupon-remove-success','Successfully removed coupon');
    }

    public function create_guest_account()
    {
        $guestAccount = [
            9999,
            'Guest',
            '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
            'guest',
            'Guest',
            'wsiphproduction@gmail.com',
            'web',
            Hash::make(Str::random(10)),
            1
        ];

        DB::insert('insert into users (id, name, password, registration_type, firstname, email, registration_source, remember_token, is_active) values (?, ?, ?, ?, ?, ?, ?, ?)', $guestAccount);
        app(AuditTrail::class)->record('user_created', 'created guest user #9999', [
            'subject_type' => User::class,
            'subject_id' => '9999',
            'reference' => '9999',
        ]);

        return User::find(9999);
    }

    public function get_shipping_fee_for_multiple_address_new(Request $request)
    {
        $locations = $request->input('locations');
        $productIds = $request->input('products', []);
        $totalFee = 0;
        $fees = [];

        // products request is now in this format
        // [
        //     {
        //         "product_id": 178,
        //         "qty": 2
        //     },
        //     {
        //         "product_id": 170,
        //         "qty": 1
        //     }
        // ]

        $carts = collect([]);

        foreach ($productIds as $product) {
            $p = Product::find($product['product_id']);
            if (!$p) continue;

            $carts->push((object)[
                'product_id' => $p->id,
                'name' => $p->name,
                'price' => $p->price,
                'paella_price' => $p->paella_price ?? 0,
                'qty' => $product['qty'],
                'photo' => $p->photos()->first() ? asset('storage/products/' . $p->photos()->first()->path) : '',
                'product' => $p,
                'qty' => $product['qty'],
            ]);
        }

        // $carts = Product::whereIn('id', $productIds)
        //     ->get()
        //     ->map(function ($product) {
        //         return (object)[
        //             'product_id' => $product->id,
        //             'name' => $product->name,
        //             'price' => $product->price,
        //             'paella_price' => $product->paella_price ?? 0,
        //             'qty' => 1,
        //             'photo' => $product->photos()->first() ? asset('storage/products/' . $product->photos()->first()->path) : '',
        //             'product' => $product
        //         ];
        //     });

        $check_customer = Auth::check() && \App\Models\DeliveryFeePromo::check_customer(Auth::id()) ? 1 : 0;

        // Handle single location
        if (is_string($locations)) {
            $fee = $this->calculateRate($locations, $carts, $check_customer);
            $fees[] = [
                'location' => $locations['city'] . ', ' . $locations['province'],
                'fee' => $fee['rate'],
                'is_baka' => $fee['is_baka'],
                'lechon_baka_service' => $fee['lechon_baka_service']
            ];
            $totalFee = $fee['rate'];
        }

        // Handle multiple locations
        if (is_array($locations)) {
            foreach ($locations as $loc) {
                $fee = $this->calculateRate($loc, $carts, $check_customer);
                $fees[] = [
                    'location' => $loc['city'] . ', ' . $loc['province'],
                    'fee' => $fee['rate'],
                    'is_baka' => $fee['is_baka'],
                    'lechon_baka_service' => $fee['lechon_baka_service']
                ];
                $totalFee += $fee['rate'];
            }
        }

        return response()->json([
            'fees' => $fees,
            'fee' => $totalFee,
            'has_baka' => collect($fees)->contains('is_baka', true),
            'lechon_baka_service_total' => collect($fees)->where('is_baka', true)->sum('lechon_baka_service')
        ]);
    }


    public function get_shipping_fee_for_multiple_address(Request $request)
    {
        $locations = $request->input('locations');
        $rate = 0;
        $totalFee = 0;

        $carts = Auth::check()
            ? Cart::where('user_id', Auth::id())->get()
            : collect(session('cart', []));

        $check_customer = Auth::check() && \App\Models\DeliveryFeePromo::check_customer(Auth::id()) ? 1 : 0;

        // Handle single location (string)
        if (is_string($locations)) {
            $totalFee = $this->calculateRate($locations, $carts, $check_customer);
        }

        // Handle multiple locations (array)
        if (is_array($locations)) {
            foreach ($locations as $loc) {
                $totalFee += $this->calculateRate($loc, $carts, $check_customer);
            }
        }

        return response()->json([
            'fee' => $totalFee
        ]);
    }

    private function calculateRate($location, $carts, $check_customer)
    {
        $rate = 0;
        $baka = 0;
        $check_product = 0;

        $location_lechon = Deliverablecities::where('is_active', 1)->where('city', $location['city'])->where('province', $location['province'])->where('item_type', 'lechon')->first();
        $location_misc = Deliverablecities::where('is_active', 1)->where('city', $location['city'])->where('province', $location['province'])->where('item_type', 'misc')->first();

        if (!empty($location_misc)) {
            $rate = $location_misc->rate;
        }

        $bakaQty = 0;

        foreach ($carts as $cart) {
            $delivery_promo = \App\Models\DeliveryFeePromo::check_product($cart->product_id);
            if ($delivery_promo == 1) {
                $check_product = 1;
            }

            $p = Product::find($cart->product_id);
            if (!$p) continue;

            if ($p->is_misc == 0) {
                $rate = $location_lechon?->rate ?? 0;
            }

            if ($p->id == 178) { // lechon baka
                $baka = 1;
                $bakaQty += $cart->qty;
            }
        }

        if ($baka == 1 && $location_lechon?->outside_manila == 0) {
            $rate = 0;
        }

        if ($check_product == 1 || $check_customer == 1) {
            $rate = 0;
        }

        return [
            'rate' => $rate,
            'is_baka' => $baka == 1 ? true : false,
            'lechon_baka_service' => $baka == 1 ? floatval(Product::whereId(270)->first()->price * $bakaQty) : 0
        ];
    }

    public function get_shipping_fee(Request $request){
        $province = $request->province;
        $city = $request->city;

        if (!$province || !$city) {
            return response()->json([
                'fee' => 0,
                'location' => $request->city .', '.$request->province
            ]);
        }

        $rate=0;
        $baka = 0;
        $check_product = 0;
        $check_customer = 0;
        //$baka_with_fee = ['Imus Cavite','Molino'];
        $location_lechon = Deliverablecities::where('is_active', 1)->where('province', $province)->where('city', $city)->where('item_type','lechon')->first();
        $location_misc = Deliverablecities::where('is_active', 1)->where('province', $province)->where('city', $city)->where('item_type','misc')->first();

        if (Auth::user()) {
            $carts = Cart::where('user_id',Auth::id())->get();
            $check_customer_promo = \App\Models\DeliveryFeePromo::check_customer(Auth::id());
            if($check_customer_promo == 1){
                $check_customer = 1;
            }

        } else {
            $carts = collect(session('cart', []));          
        }

        if(!empty($location_misc)){
            $rate = $location_misc->rate;
        }  
        $bakaQty = 0;      
        foreach($carts as $cart){
            
            $delivery_promo = \App\Models\DeliveryFeePromo::check_product($cart->product_id);
            if($delivery_promo == 1){
                $check_product = 1;
            }

            $p = Product::whereId($cart->product_id)->first();
            if($p->is_misc == 0){
                if(!$location_lechon)
                    $rate = 0;
                else
                    $rate = $location_lechon->rate;
            }
            if($p->id == 178 ) // if lechon baka
            {
                $baka = 1;
                $bakaQty += $cart->qty;
            }
        }

        if(!isset($rate)){
            $rate = 0 ;
        }

        if($check_product == 1 || $check_customer == 1){
            $rate = 0;
        }

        if ($baka == 1 && $location_lechon->outside_manila == 0) {
            $rate = 0;
        }

        $bakaServicePrice = 0;

        if ($baka == 1) {
            $bakaServicePrice = Product::whereId(270)->first()->price * $bakaQty;
        }

        if ($request->has('force_fee')) {
            return $rate;
        } else {
            return response()->json([
                'fee' => $rate,
                'location' => $request->city .', '.$request->province,
                'is_baka' => $baka == 1 ? true : false,
                'lechon_baka_service' => floatval($bakaServicePrice)
            ]);
        }
    }  

    public function cartCount(Request $request)
    {
        if (auth()->check()) {
            $cart = Cart::where('user_id', Auth::id())->get();

            $carts = $cart->reject(function ($item) {
                return data_get($item, 'product_id') == 270;
            });

            return response()->json([
                'totalItems' => $carts->count()
            ]);
        } else {
            $cart = session('cart', []);

            $carts = collect($cart)->reject(function ($item) {
                return data_get($item, 'product_id') == 270;
            });

            session(['cart' => $carts->values()->all()]);

            return response()->json([
                'totalItems' => $carts->count()
            ]);
        }
    }

    public function getCart(Request $request)
    {
        if (auth()->check()) {
            $cart = Cart::where('user_id', Auth::id())
                        ->with('product.photos')
                        ->get();
        } else {
            // Normalize session cart to collection
            $cart = collect(session('cart', []));
        }

        // Works for both session arrays AND model objects
        $carts = $cart->reject(function ($item) {
            return data_get($item, 'product_id') == 270;
        });

        if (!auth()->check()) {
            $carts = $carts->values()->all();
        }

        return response()->json([
            'cart' => $carts
        ]);
    }


    public function removeCart(Request $request)
    {
        if (auth()->check()) {
            $cart = Cart::where('user_id', Auth::id())
                ->where('product_id', $request->product_remove_id)
                ->where('paella', $request->paella == 1)
                ->first();

                
            if ($cart) {
                app(AuditTrail::class)->deleteWhere(
                    Cart::where('product_id', $request->product_remove_id)
                        ->where('user_id', Auth::id())
                        ->where('paella', $request->paella == 1)
                );
            }

            if ($request->product_remove_id == 178) {
                app(AuditTrail::class)->deleteWhere(
                    Cart::where('product_id', 270)->where('user_id', Auth::id())
                );
            }
        } else {
            $cart = session('cart', []);
            $productId = (int) $request->product_remove_id;
            $paella = (int) $request->paella;
    
            // Filter out the Cart objects by checking product_id directly
            $filtered = array_values(array_filter($cart, function ($item) use ($productId, $paella) {
                return (int) $item['product_id'] !== $productId || (int) $item['paella'] !== $paella;
            }));

            if ($productId == 178) {
                $filtered = array_values(array_filter($filtered, function ($item) {
                    return (int) $item['product_id'] !== 270;
                }));
            }
    
            session(['cart' => $filtered]);
        }
    
        return response()->json([
            'success' => true,
            'message' => 'Product removed from cart'
        ]);
    }

    public function generateUniqueEmail($baseEmail) {
        $emailParts = explode('@', $baseEmail);
        $localPart = $emailParts[0];
        $domainPart = $emailParts[1];
        $counter = 1;

        while (User::where('email', $baseEmail)->exists()) {
            $baseEmail = $localPart . '-' . $counter . '@' . $domainPart;
            $counter++;
        }

        return $baseEmail;
    }

    private function createSalesHeaderWithUniqueOrderNumber(array $attributes): SalesHeader
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $orderNumber = $this->nextAvailableSalesOrderNumber();

            try {
                return SalesHeader::create(array_merge($attributes, [
                    'order_number' => $orderNumber,
                ]));
            } catch (QueryException $exception) {
                if (!$this->isOrderNumberUniqueViolation($exception) || $attempt === 9) {
                    throw $exception;
                }
            }
        }

        throw new \RuntimeException('Could not allocate a unique sales order number.');
    }

    private function nextAvailableSalesOrderNumber(): string
    {
        $lastOrder = SalesHeader::withTrashed()
            ->whereNull('parent_sales_header_id')
            ->whereRaw('order_number REGEXP "^[0-9]{7}$"')
            ->max('order_number');

        $nextOrder = $lastOrder ? intval($lastOrder) + 1 : 1;

        do {
            $orderNumber = sprintf('%07d', $nextOrder);
            $nextOrder++;
        } while (SalesHeader::withTrashed()->where('order_number', $orderNumber)->exists());

        return $orderNumber;
    }

    private function isOrderNumberUniqueViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'ecommerce_sales_headers_order_number_unique')
            || (
                str_contains($message, 'ecommerce_sales_headers.order_number')
                && (str_contains($message, 'duplicate') || str_contains($message, 'unique'))
            );
    }
}
