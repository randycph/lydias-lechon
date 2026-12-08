<?php

namespace App\Http\Controllers\EcommerceControllers;

use App\Services\AuditTrail;

use App\Http\Requests\GiftCertificateRequest;
use App\Models\Permission;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\EcommerceModel\GiftCertificate;
use App\Helpers\ListingHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\EcommerceModel\SalesHeader;
use Illuminate\Support\Facades\Response;
use App\Models\User;

class GiftCertificateController extends Controller
{
    private $searchFields = ['code', 'status'];

    public function __construct()
    {
        Permission::module_init($this, 'gift_certificate');
    }


    public function index()
    {
        $listing = new ListingHelper('desc', 10, 'id');
        $giftcertificate = $listing->simple_search(GiftCertificate::class, $this->searchFields);

        $filter = $listing->get_filter($this->searchFields);
        $searchType = 'simple_search';

        return view('admin.giftcertificate.index', compact('giftcertificate', 'filter', 'searchType'));
    }

    public function verify(Request $request)
    {
        $coupon = GiftCertificate::whereCode($request->coupon)->whereStatus('Unused')->first();

        if (empty($coupon)) {
            return response()->json([
                'success' => 0
            ]);
        } else {
            return response()->json([
                'success' => 1,
                'rate' => number_format($coupon->amount, 2),
                'rate2' => (int)$coupon->amount,
                'code' => $request->coupon
            ]);
        }
    }

    public function upload()
    {

        return view('admin.giftcertificate.upload');
    }

    public function upload_submit(Request $request)
    {
        //$data='';
        $validate = $this->validate_upload($request->file('uploaded_file'));
        if ($validate['errors'] > 0) {
            app(AuditTrail::class)->record(
                'gift_certificate_import_rejected',
                'rejected a gift certificate import file',
                [
                    'subject_type' => GiftCertificate::class,
                    'new_values' => json_encode([
                        'validation_error_count' => $validate['errors'],
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

            return back()->with('error', $validate['remark']);
        }

        $x = 0;
        $file = fopen($request->file('uploaded_file'), 'r');
        while (($d = fgetcsv($file)) !== FALSE) {
            $x++;
            if ($x > 1) {
                $insert = GiftCertificate::create([
                    'code' => $d[0],
                    'amount' => $d[1],
                    'gc_type' => $d[2],
                    'serial_number' => $d[3],
                    'status' => 'Unused',
                    'user_id' => Auth::id()
                ]);
            }
        }
        fclose($file);

        app(AuditTrail::class)->record('gift_certificate_imported',
            'imported ' . max(0, $x - 1) . ' gift certificates',
            [
                'subject_type' => GiftCertificate::class,
                'new_values' => json_encode(['imported_count' => max(0, $x - 1)]),
            ]
        );

        return back()->with('success', 'Successfully added new codes');
    }

    public function validate_upload($file)
    {
        $data['remark'] = '';
        $data['errors'] = 0;

        $file = fopen($file, "r");
        $x = 0;
        $code_type = array("E-GIFT", "PHYSICAL GC", "COMPLEMENTARY");
        while (($d = fgetcsv($file)) !== FALSE) {
            $x++;

            if ($x > 1) {
                $gc = GiftCertificate::whereCode($d[0])->count();
                if ($gc > 0) {
                    $data['errors']++;
                    $data['remark'] .= '<br>' . $d[0] . ' already exist';
                }

                if ((float) $d[1] <= 0) {
                    $data['errors']++;
                    $data['remark'] .= '<br>' . $d[0] . ' has invalid amount - ' . $d[1];
                }

                if (!in_array(strtoupper($d[2]), $code_type)) {
                    $data['errors']++;
                    $data['remark'] .= '<br>' . $d[0] . ' has invalid GC type. Allowed GC types: E-gift, Physical GC, Complementary';
                }
            }
        }
        fclose($file);
        return $data;
    }

    public function export()
    {
        $headers = array(
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=GC_Codes" . date('Ymdhis') . ".csv",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        );

        $gc = GiftCertificate::all();
        $columns = array('Code', 'Amount', 'GC Type', 'Serial#', 'Status', 'Added By', 'Sales#', 'Customer', 'Added On', 'Updated On');

        $callback = function () use ($gc, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($gc as $g) {
                fputcsv($file, array($g->code, $g->amount, $g->gc_type, $g->status, $g->serial_number, $g->user->name, $g->sales->order_number, $g->sales->customer_name, $g->created_at, $g->updated_at));
            }
            fclose($file);
        };
        app(AuditTrail::class)->record('gift_certificate_export_requested',
            'requested a gift certificate CSV export',
            [
                'subject_type' => GiftCertificate::class,
                'new_values' => json_encode(['record_count' => $gc->count()]),
            ]
        );

        return Response::stream($callback, 200, $headers);
    }

    public function create()
    {
        $giftcertificate = GiftCertificate::all();

        $customers = User::where('role_id', 6)->where('is_active', 1)->get();

        return view('admin.giftcertificate.create', compact('giftcertificate', 'customers'));
    }

    public function store(Request $request)
    {
        $save = GiftCertificate::create([
            'code' => $request->code,
            'amount' => $request->amount,
            'gc_type' => $request->gc_type,
            'status' => (isset($request->status) ? 'Used' : 'Unused'),
            'user_id' => Auth::id(),
            'sales_header_id' => $request->sales_header_id,
            'customer_id' => is_array($request->customer) ? $request->customer[0] ?? null : $request->customer,
        ]);

        return back()->with('success', 'Successfully saved new gift certificate!');
        //        return $request;
    }


    public function show($id)
    {
        //
    }


    public function edit($id)
    {
        $giftcertificate = GiftCertificate::findOrFail($id);

        $customers = User::where('role_id', 6)
            ->where('is_active', 1)
            ->get();

        return view('admin.giftcertificate.edit', compact('giftcertificate', 'customers'));
    }


    public function update(Request $request, $id)
    {

        $save = GiftCertificate::findOrFail($id)->update([
            'code' => $request->code,
            'amount' => $request->amount,
            'gc_type' => $request->gc_type,
            'status' => (isset($request->status) ? 'Used' : 'Unused'),
            'user_id' => Auth::id(),
            'sales_header_id' => $request->sales_header_id
        ]);

        return redirect()->route('gift-certificate.index')->with('success', 'Successfully updated gift certificate!');
    }

    public function change_status(Request $request)
    {
        if (empty($request->pages)) {
            return back()->with('error', 'Please select at least one gift certificate!');
        }

        if (empty($request->status)) {
            return back()->with('error', 'Please enter Sales or JO#!');
        }

        $sale = SalesHeader::where('order_number', $request->status)->first();

        $ids = explode("|", $request->pages);

        if (empty($sale)) {
            return back()->with('error', 'Sales or JO#: ' . $request->status . ' does not exist!');
        }

        $gcs = GiftCertificate::where('sales_header_id', $sale->id)->get();

        if (count($gcs) > 0) {
            return back()->with('error', 'The ' . $request->status . ' has already been used!');
        }

        $amount = 0;

        if ($ids) {

            foreach ($ids as $id) {
                app(AuditTrail::class)->updateWhere(GiftCertificate::where('id', $id)->where('status', 'Unused'), [
                    'status'  => 'Used',
                    'sales_header_id'  => $sale->id,
                    'claimed_at'  => now(),
                    'user_id' => Auth::user()->id
                ]);
            }

            foreach ($ids as $id) {
                $amount = GiftCertificate::where('id', $id)->first()->amount;

                $sale->discount_amount += $amount;
            }

            $sale->save();
        }

        return back()->with('success',  __('standard.pages.status_success', ['STATUS' => 'Used']));
    }

    public function destroy($id)
    {
        //
    }

    public function single_delete(Request $request)
    {
        $giftcertificate = GiftCertificate::findOrFail($request->pages);
        $giftcertificate->update(['user_id' => Auth::id()]);
        $giftcertificate->delete();


        return back()->with('success', 'Successfully deleted gift certificate!');
    }

    public function multiple_delete(Request $request)
    {
        $giftcertificate = explode("|", $request->pages);

        foreach ($giftcertificate as $gc) {
            app(AuditTrail::class)->updateWhere(GiftCertificate::whereId($gc), ['user_id' => Auth::id()]);
            app(AuditTrail::class)->deleteWhere(GiftCertificate::whereId($gc));
        }

        return back()->with('success', 'Successfully deleted gift certificate(s)!');
    }

    public function restore($id)
    {
        GiftCertificate::withTrashed()->find($id)->update(['user_id' => Auth::id()]);
        app(AuditTrail::class)->restoreWhere(GiftCertificate::whereId($id));

        return back()->with('success', 'Successfully restored gift certificate!');
    }

    public function validateGiftCheque(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'code' => 'required|string'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first('code') ?: 'Code is required.',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $code = trim((string) $request->input('code'));

            $gc = GiftCertificate::where('code', $code)
                ->whereNull('deleted_at')
                ->where('status', 'Unused')
                ->whereNull('sales_header_id')
                ->first();

            if (!$gc) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gift cheque is invalid or already used.'
                ], 422);
            }

            if (!empty($gc->user_id) && auth()->check() && (int) $gc->user_id !== (int) auth()->id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This gift cheque is not assigned to your account.'
                ], 422);
            }

            if (isset($gc->isApproved) && (string) $gc->isApproved !== '1') {
                return response()->json([
                    'success' => false,
                    'message' => 'Gift cheque is not yet approved.'
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Gift cheque applied successfully.',
                'amount' => (float) $gc->amount,
                'gift_cheque' => [
                    'id' => $gc->id,
                    'code' => $gc->code,
                    'amount' => (float) $gc->amount,
                    'gc_type' => $gc->gc_type,
                ]
            ]);
        } catch (\Throwable $e) {
            \Log::error('validateGiftCheque failed', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Server error while validating gift cheque.'
            ], 500);
        }
    }
}
