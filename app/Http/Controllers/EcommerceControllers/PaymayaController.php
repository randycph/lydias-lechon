<?php

namespace App\Http\Controllers\EcommerceControllers;

use App\Services\AuditTrail;

use App\EcommerceModel\CouponCart;
use App\Models\Permission;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\EcommerceModel\SalesHeader;
use App\EcommerceModel\SalesDetail;
use App\EcommerceModel\SalesPayment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
Use Illuminate\Support\Facades\Redirect;

class PaymayaController extends Controller
{

    public function pk(){
        return (config('services.paymaya.public_key'));  // test
        //return base64_encode('pk-bzhgBQYUAtCvLa0PEPQiWGHeqrDLCEAnNKi7LhJLECY'); // beta
        // return base64_encode('pk-2oMK4D8wMUbKXay0VjLHk84OiKIuTfA2YsrdSH9o844');
            
            
    }

    public function sk(){
        return (config('services.paymaya.secret_key')); //test
        //return base64_encode('sk-XU2KylKnROUoiOkxzZ4hSEGDssFqIqDtsKhjW2i6mlV');  //beta
        // return base64_encode('sk-iLyM468U8VeXEOywY2ALFyxjuQCWDGS7bWagzCDccJG');  
    
    }

    public function paymaya_url(){
        return config('services.paymaya.url'); // test
        //return 'https://pg.paymaya.com/checkout/v1/checkouts/';
      
        // return 'https://pg.paymaya.com/checkout/v1/checkouts';
    }

  

    

    public function check_paymaya($id)
    {
        $salesPayment = SalesPayment::findOrFail($id);
        $salesHeader  = $salesPayment->sales;
        $transactionReference = optional($salesHeader)->order_number
            ?: optional($salesHeader)->id
            ?: $salesPayment->sales_header_id;

        // Already paid? Do nothing (idempotent)
        if ($salesPayment->status === 'PAID') {
            return true;
        }

        try {
            $res = Http::withOptions(['verify' => false])
                ->withHeaders([
                    'Authorization' => 'Basic ' . base64_encode($this->sk() . ':'), // sk:
                    'Content-Type'  => 'application/json',
                ])
                ->get($this->paymaya_url() . '/' . $salesPayment->receipt_number);

            if (!$res->successful()) {
                $this->recordPaymayaLookupFailure($salesPayment, $salesHeader, $res->status());
                return false;
            }

            $data = $res->json();

            /**
             * FFICIAL SUCCESS CONDITIONS
             */
            if (
                ($data['status'] ?? null) !== 'COMPLETED' ||
                ($data['paymentStatus'] ?? null) !== 'PAYMENT_SUCCESS'
            ) {
                app(AuditTrail::class)->record(
                    'payment_provider_result',
                    'Paymaya API reported a non-success payment result for transaction #'
                        . $transactionReference,
                    [
                        'actor_id' => null,
                        'actor_name' => 'Paymaya API (TLS verification disabled)',
                        'session_owner_id' => null,
                        'subject_type' => SalesPayment::class,
                        'subject_id' => (string) $salesPayment->id,
                        'reference' => (string) $transactionReference,
                        'old_values' => json_encode([
                            'amount' => $salesPayment->amount,
                            'status' => $salesPayment->status,
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                        'new_values' => json_encode([
                            'provider_status' => $data['status'] ?? null,
                            'provider_payment_status' => $data['paymentStatus'] ?? null,
                            'local_payment_updated' => false,
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );

                return false;
            }

            /**
             * CORRECT AMOUNT SOURCE (post-payment)
             */
            $paidAmount = (float)
                $data['paymentDetails']['responses']['efs']['amount']['total']['value'];

            $oldPaymentValues = [
                'amount' => $salesPayment->amount,
                'status' => $salesPayment->status,
            ];

            // =========================
            // UPDATE PAYMENT RECORD
            // =========================
            $salesPayment->update([
                'amount' => $paidAmount,
                'status' => 'PAID',
            ]);

            app(AuditTrail::class)->record(
                'payment_provider_result',
                'Paymaya API reported successful payment for transaction #' . $salesHeader->order_number,
                [
                    'actor_id' => null,
                    'actor_name' => 'Paymaya API (TLS verification disabled)',
                    'session_owner_id' => null,
                    'subject_type' => SalesPayment::class,
                    'subject_id' => (string) $salesPayment->id,
                    'reference' => (string) $salesHeader->order_number,
                    'old_values' => json_encode($oldPaymentValues, JSON_INVALID_UTF8_SUBSTITUTE),
                    'new_values' => json_encode([
                        'amount' => $paidAmount,
                        'status' => 'PAID',
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

            // =========================
            // CONFIRM MAIN SALES
            // =========================
            $salesHeader->update([
                'isConfirm'       => 1,
                'confirmed_by'    => 'Customer',
                'confirmed_on'    => now(),
                'confirm_remarks' => 'Auto confirm via Maya checkout',
                'updated_at'      => $salesHeader->created_at,
            ]);

            if ($salesHeader->delivery_status == 'Waiting for Payment' || $salesHeader->delivery_status == ''  || is_null($salesHeader->delivery_status)) {
                app(AuditTrail::class)->updateWhere(SalesHeader::whereId($salesHeader->id), ['delivery_status' => 'Processing Stock']);
            }

            // =========================
            // CONFIRM SUB-SALES
            // =========================
            $subSales = SalesHeader::where('parent_sales_header_id', $salesHeader->id)->get();
            foreach ($subSales as $sub) {
                $sub->update([
                    'isConfirm'       => 1,
                    'confirmed_by'    => 'Customer',
                    'confirmed_on'    => now(),
                    'confirm_remarks' => 'Auto confirm via Maya checkout',
                    'updated_at'      => $sub->created_at,
                ]);

                if ($sub->delivery_status == 'Waiting for Payment' || $sub->delivery_status == '') {
                    app(AuditTrail::class)->updateWhere(SalesHeader::whereId($sub->id), ['delivery_status' => 'Processing Stock']);
                }

                $sub->assign_to_production_branch($sub, 1);
            }

            // Assign production branch (main)
            $salesHeader->assign_to_production_branch($salesHeader, 1);

            // Mark coupon as used
            if ($salesHeader->discount_amount > 0) {
                app(AuditTrail::class)->updateWhere(
                    CouponCart::where('sales_header_id', $salesHeader->id),
                    ['status' => 1]
                );
            }

            return true;

        } catch (\Throwable $th) {
            app(AuditTrail::class)->record(
                'payment_provider_lookup_failed',
                'Paymaya API lookup raised an error for payment #' . $salesPayment->id,
                [
                    'actor_id' => null,
                    'actor_name' => 'Paymaya API (TLS verification disabled)',
                    'session_owner_id' => null,
                    'subject_type' => SalesPayment::class,
                    'subject_id' => (string) $salesPayment->id,
                    'reference' => (string) $transactionReference,
                    'new_values' => json_encode([
                        'error_type' => get_class($th),
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );
            return false;
        }
    }

    private function recordPaymayaLookupFailure(
        SalesPayment $salesPayment,
        ?SalesHeader $salesHeader,
        int $responseStatus
    ): void {
        $reference = $salesHeader
            ? ($salesHeader->order_number ?: $salesHeader->id)
            : $salesPayment->sales_header_id;

        app(AuditTrail::class)->record(
            'payment_provider_lookup_failed',
            'Paymaya API lookup failed for payment #' . $salesPayment->id,
            [
                'actor_id' => null,
                'actor_name' => 'Paymaya API (TLS verification disabled)',
                'session_owner_id' => null,
                'subject_type' => SalesPayment::class,
                'subject_id' => (string) $salesPayment->id,
                'reference' => (string) $reference,
                'response_status' => $responseStatus,
                'old_values' => json_encode([
                    'amount' => $salesPayment->amount,
                    'status' => $salesPayment->status,
                ], JSON_INVALID_UTF8_SUBSTITUTE),
            ]
        );
    }

    public function success(){        
        $tag = $this->check_paymaya($_GET['id']);   
        $order = SalesPayment::find($_GET['id']);
        if(Auth::guest())
            return redirect()->route('confirmation',['id' => $order->sales->HashOrderNumber, 'payment_successful' => 'yes', 'order_no' => $order->sales->order_number]);
        else
            return redirect()->route('order-history',['payment_successful' => 'yes', 'order_no' => $order->sales->order_number]);
    }

    public function webhook_receive(Request $request)
    {
        $reference = $request->input('id');
        if (!is_scalar($reference)) {
            $reference = null;
        }

        $payloadFields = array_values(array_filter(
            array_keys($request->all()),
            'is_string'
        ));
        sort($payloadFields);

        app(AuditTrail::class)->record(
            'payment_callback_unavailable',
            'received a Paymaya payment callback with no implemented handler',
            [
                'reference' => $reference === null ? null : (string) $reference,
                'response_status' => 501,
                'new_values' => json_encode([
                    'result' => 'not_implemented',
                    'payload_fields' => $payloadFields,
                ], JSON_INVALID_UTF8_SUBSTITUTE),
            ]
        );

        return response()->json([
            'message' => 'This payment callback is not configured. No payment changes were made.',
        ], 501);
    }

    public function failure(){
        $update = app(AuditTrail::class)->updateWhere(SalesPayment::whereId($_GET['id']), [
            'status' => 'CANCELLED'
        ]);
        // $delete = SalesPayment::whereId($_GET['id'])->delete();
     
        $order = SalesPayment::whereId($_GET['id'])->withTrashed()->first();
        if ($order) {
            app(AuditTrail::class)->recordPaymentSignal($order, 'failure return');
        }

        if(Auth::guest())
            return redirect()->route('confirmation',['id' => $order->sales->HashOrderNumber, 'order_cancelled' => 'cancelled', 'order_no' => $order->sales->order_number]);
        else
            return redirect()->route('order-history',['order_cancelled' => 'cancelled', 'order_no' => $order->sales->order_number]);
    }
    public function cancel(){
        $update = app(AuditTrail::class)->updateWhere(SalesPayment::whereId($_GET['id']), [
            'status' => 'CANCELLED'
        ]);
        // $delete = SalesPayment::whereId($_GET['id'])->delete();
        
        $order = SalesPayment::whereId($_GET['id'])->withTrashed()->first();
        if ($order) {
            app(AuditTrail::class)->recordPaymentSignal($order, 'cancellation return');
        }

        if(Auth::guest())
            return redirect()->route('confirmation',['id' => $order->sales->HashOrderNumber, 'order_cancelled' => 'cancelled', 'order_no' => $order->sales->order_number]);
        else
            return redirect()->route('order-history',['order_cancelled' => 'cancelled', 'order_no' => $order->sales->order_number]);
    }

    public function success_wh(Request $request)
    {      
        if(strval($request->isPaid) == 1){
            if($request->status == 'PAYMENT_SUCCESS'){
                $payment = SalesPayment::where('receipt_number',$request->id)->first();

                if ($payment === null) {
                    $this->recordProviderCallback($request, 'success webhook with no matching payment');
                    return response('No Content', 204);                    
                }
                else{
                    if($payment->status <> 'PAID'){
                        $oldPaymentValues = [
                            'amount' => $payment->amount,
                            'status' => $payment->status,
                        ];
                        $update_payment = app(AuditTrail::class)->updateWhere(SalesPayment::where('receipt_number', $request->id), [
                            'amount' => $request->amount,
                            'status' => 'PAID'
                        ]);
                        $payment->refresh();
                        if ($update_payment > 0) {
                            app(AuditTrail::class)->record(
                                'payment_provider_result',
                                'Paymaya callback reported successful payment for transaction #' . $payment->sales->order_number,
                                [
                                    'actor_id' => null,
                                    'actor_name' => 'Paymaya callback (unverified)',
                                    'session_owner_id' => null,
                                    'subject_type' => SalesPayment::class,
                                    'subject_id' => (string) $payment->id,
                                    'reference' => (string) $payment->sales->order_number,
                                    'old_values' => json_encode($oldPaymentValues, JSON_INVALID_UTF8_SUBSTITUTE),
                                    'new_values' => json_encode([
                                        'amount' => $payment->amount,
                                        'status' => $payment->status,
                                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                                ]
                            );
                        }
                        if ($payment->sales_header_id) {
                            $sale = SalesHeader::find($payment->sales_header_id);
                            $sale->isConfirm = 1;
                            $sale->confirmed_by = 'Customer';
                            $sale->confirmed_on = date('Y-m-d H:i:s');
                            $sale->confirm_remarks = 'Auto confirm via Paymaya checkout';
                            $sale->save();

                            if ($sale->delivery_status == 'Waiting for Payment' || $sale->delivery_status == '' || is_null($sale->delivery_status)) {
                                app(AuditTrail::class)->updateWhere(SalesHeader::whereId($sale->id), ['delivery_status' => 'Processing Stock']);
                            }
                        }
                        return response('Ok', 200);   
                    }else{
                        return response('Accepted', 202); 
                    }
                }               
            }
        }

        $this->recordProviderCallback($request, 'non-success payment webhook');

        return response('No Content', 204); 
        
    }

    public function failure_wh(Request $request){
        $update = app(AuditTrail::class)->updateWhere(SalesPayment::where('receipt_number', $request->id), [
            'status' => 'CANCELLED'
        ]);
        // $update = SalesPayment::where('receipt_number',$request->id)->delete();

        $this->recordProviderCallback($request, 'failure webhook');

        return response('Ok', 200);  
    }

    public function expired_wh(Request $request){
        // $update = app(AuditTrail::class)->updateWhere(SalesPayment::where('receipt_number', $request->id), [
        //     'status' => 'CANCELLED'
        // ]);
        // $update = SalesPayment::where('receipt_number',$request->id)->delete();
        
        $this->recordProviderCallback($request, 'expired webhook');

        return response('Ok', 200);  
    }

    public function checkout_success(Request $request){       
        $this->recordProviderCallback($request, 'checkout success callback');

        return response('Ok', 200);  
    }
    public function checkout_failure(Request $request){       
        $this->recordProviderCallback($request, 'checkout failure callback');

        return response('Ok', 200);  
    }
    public function checkout_dropout(Request $request){       
        $this->recordProviderCallback($request, 'checkout dropout callback');

        return response('Ok', 200);  
    }

    private function recordProviderCallback(Request $request, string $signal): void
    {
        $receiptNumber = $request->input('id')
            ?? $request->input('checkoutId')
            ?? $request->input('checkout_id');

        $reference = is_scalar($receiptNumber) && (string) $receiptNumber !== ''
            ? (string) $receiptNumber
            : null;
        $payloadFields = array_values(array_filter(array_keys($request->all()), 'is_string'));
        sort($payloadFields);

        $payments = $reference === null
            ? collect()
            : SalesPayment::with('sales')->where('receipt_number', $reference)->get();

        if ($payments->isEmpty()) {
            app(AuditTrail::class)->record(
                'payment_signal',
                'received Paymaya ' . $signal . ' with no matching payment',
                [
                    'actor_id' => null,
                    'actor_name' => 'Paymaya callback (unverified)',
                    'session_owner_id' => null,
                    'reference' => $reference,
                    'new_values' => json_encode([
                        'matched_payment' => false,
                        'payload_fields' => $payloadFields,
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

            return;
        }

        foreach ($payments as $payment) {
            $orderNumber = $payment->sales ? $payment->sales->order_number : $payment->order_number;
            app(AuditTrail::class)->record(
                'payment_signal',
                'received Paymaya ' . $signal . ' for transaction #' . $orderNumber,
                [
                    'actor_id' => null,
                    'actor_name' => 'Paymaya callback (unverified)',
                    'session_owner_id' => null,
                    'subject_type' => SalesPayment::class,
                    'subject_id' => (string) $payment->id,
                    'reference' => (string) $orderNumber,
                    'new_values' => json_encode([
                        'matched_payment' => true,
                        'payload_fields' => $payloadFields,
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );
        }
    }
    

    public function pay(Request $request)
    {        
        $sales = null;
        $payment = null;

        try {
            $sales = SalesHeader::with('items')->where('id', $request->sales_header_id)->first();

            $request['sales_header_id'] = $sales->id;

            if ($sales && $sales->items && count($sales->items) == 0) {
                return Redirect::back()->withErrors(['error' => 'No items found in the sales order.']);
            }

            $payment = SalesPayment::create([
                'sales_header_id' => $sales->id,
                'payment_type' => 'Paymaya',
                'amount' => $request->amount,
                'status'  => 'PENDING',
                'payment_date'  => date('Y-m-d'),
                'receipt_number'  => '',
                'created_by' => $sales?->user_id
            ]);

            $checkoutId = $this->get_checkoutId($request, $payment);

            if (!is_array($checkoutId)
                || empty($checkoutId['checkoutId'])
                || empty($checkoutId['redirectUrl'])) {
                throw new \RuntimeException('Paymaya did not return a checkout URL.');
            }

            $update_payment = $payment->update([
                'receipt_number' => $checkoutId['checkoutId']
            ]);

            app(AuditTrail::class)->record(
                'payment_started',
                'started Paymaya payment for transaction #' . $sales->order_number,
                [
                    'subject_type' => SalesPayment::class,
                    'subject_id' => (string) $payment->id,
                    'reference' => (string) $sales->order_number,
                    'new_values' => json_encode([
                        'payment_type' => 'Paymaya',
                        'amount' => $payment->amount,
                        'status' => 'PENDING',
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );
            
            return Redirect::to($checkoutId['redirectUrl']);
        } catch (\Throwable $th) {
            logger('PAYMAYA ERROR:', ['error' => $th->getMessage()]);

            if ($payment instanceof SalesPayment && $sales) {
                app(AuditTrail::class)->record(
                    'payment_handoff_failed',
                    'could not start Paymaya checkout for transaction #' . $sales->order_number,
                    [
                        'subject_type' => SalesPayment::class,
                        'subject_id' => (string) $payment->id,
                        'reference' => (string) $sales->order_number,
                        'new_values' => json_encode([
                            'payment_type' => 'Paymaya',
                            'amount' => $payment->amount,
                            'status' => $payment->status,
                            'failure_stage' => 'provider_checkout',
                        ], JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );
            }

            return Redirect::back()->withErrors(['error' => 'An error occurred while processing your payment. Please try again later.']);
        }
    }

    public function paydata($id,$amount,$checkoutId){
        

    }

    public function get_checkoutId($request, $payment)
    {
        $payload = json_decode($this->postdata($request->sales_header_id, $request->amount, $payment), true);

        $res = Http::withOptions(['verify' => false])
            ->withHeaders([
                'Authorization' => 'Basic ' . base64_encode($this->pk() . ':'),
                'Content-Type'  => 'application/json',
            ])
            ->post($this->paymaya_url(), $payload);

        return $res->json();
    }

    public function postdata($id,$amount, $payment){
        $sale = SalesHeader::find($id);

        $items = [];

        $productsAmount = 0;

        foreach ($sale->items as $i) {
            $items[] = [
                "name" => $i?->product_name ?? '',
                "quantity" => (int) $i->qty,
                "code" => (string) $i->product_id,
                "description" => "",
                "amount" => [
                    "value" => (float) $i->gross_amount,
                    "details" => [
                        "discount" => 0,
                        "serviceCharge" => 0,
                        "shippingFee" => 0,
                        "tax" => 0,
                        "subtotal" => (float) $i->gross_amount,
                    ]
                ],
                "totalAmount" => [
                    "value" => (float) $i->gross_amount,
                    "details" => [
                        "discount" => 0,
                        "serviceCharge" => 0,
                        "shippingFee" => 0,
                        "tax" => 0,
                        "subtotal" => (float) $i->gross_amount,
                    ]
                ]
            ];

            $productsAmount += (float) $i->gross_amount;
        }

        $discount = 0;

        if ($sale && $sale->discount_amount > 0) {
            $discount = $sale->discount_amount;
            $amount = (float) $amount;
            $discount = (float) $sale->discount_amount;
        }

        $amount = (float) $amount;
        $deliveryFee = (float) $sale->delivery_fee_amount ?? 0;
        $firstName = explode(' ', trim($sale->customer_name))[0] ?? $sale->customer_name;
        $lastName = trim(str_replace($firstName, '', $sale->customer_name)) ?: $firstName;
        $postData = [
            "totalAmount" => [
                "value" => (float) $amount,
                "currency" => "PHP",
                "details" => [
                    "discount" => $discount,
                    "serviceCharge" => 0,
                    "shippingFee" => $deliveryFee,
                    "tax" => 0,
                    "subtotal" => $productsAmount
                ]
            ],
            "buyer" => [
                "firstName" => $firstName,
                "middleName" => null,
                "lastName" => $lastName,
                "birthday" => "",
                "customerSince" => "",
                "sex" => "",
                "contact" => [
                    "phone" => $sale->customer_contact_number,
                    "email" => $sale->email
                ],
                "shippingAddress" => [
                    "firstName" => $sale->customer_name,
                    "middleName" => null,
                    "lastName" => null,
                    "phone" => $sale->customer_contact_number,
                    "email" => $sale->email,
                    "line1" => trim(str_replace(["\r", "\n", "'"], ' ', $sale->customer_delivery_adress)),
                    "line2" => null,
                    "city" => "Metro Manila",
                    "state" => "NCR",
                    "zipCode" => "1700",
                    "countryCode" => "PH",
                    "shippingType" => "ST"
                ],
                "billingAddress" => [
                    "line1" => trim(str_replace(["\r", "\n", "'"], ' ', $sale->customer_delivery_adress)),
                    "line2" => null,
                    "city" => "Metro Manila",
                    "state" => "NCR",
                    "zipCode" => "1700",
                    "countryCode" => "PH"
                ]
            ],
            "items" => $items,
            "redirectUrl" => [
                "success" => route('paymaya-success').'?id='.$payment->id,
                "failure" => route('paymaya-failure').'?id='.$payment->id,
                "cancel" => route('paymaya-cancel').'?id='.$payment->id
            ],
            "requestReferenceNumber" => $sale->order_number,
            "metadata" => new \stdClass()
        ];

        return json_encode($postData);
    }
}
