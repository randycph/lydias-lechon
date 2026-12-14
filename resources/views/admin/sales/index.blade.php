@extends('admin.layouts.app')

@section('pagetitle')
    Sales Transaction Manager
@endsection

@section('pagecss')
    <link href="{{ asset('lib/bselect/dist/css/bootstrap-select.css') }}" rel="stylesheet">
    <link href="{{ asset('lib/bootstrap-tagsinput/bootstrap-tagsinput.css') }}" rel="stylesheet">
    <link href="{{ asset('lib/ion-rangeslider/css/ion.rangeSlider.min.css') }}" rel="stylesheet">
    <style>
        .row-selected {
            background-color: #92b7da !important;
        }
        .bootstrap-select > .dropdown-toggle {
            background-color: #ffffff !important;
            border: 1px solid #ced4da;
            color: #495057;
        }

        .bootstrap-select > .dropdown-toggle:focus,
        .bootstrap-select > .dropdown-toggle:active {
            background-color: #ffffff !important;
            border-color: #86b7fe;
            box-shadow: 0 0 0 0.2rem rgba(13,110,253,.25);
        }
    </style>
@endsection

@section('content')

    <div class="container pd-x-0" style="max-width:100%;">
        <div class="d-sm-flex align-items-center justify-content-between mg-b-20 mg-lg-b-25 mg-xl-b-30">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb breadcrumb-style1 mg-b-5">
                        <li class="breadcrumb-item" aria-current="page"><a href="{{route('dashboard')}}">CMS</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Sales Transaction</li>
                    </ol>
                </nav>
                <h4 class="mg-b-0 tx-spacing--1">Sales Transaction Manager</h4>
            </div>
        </div>

        <div class="row row-sm">

            <!-- Start Filters -->
            <div class="col-md-12">
                <div class="filter-buttons">
                    <div class="d-md-flex bd-highlight">
                        <form id="filterForm">
                        <table width="100%">
                            <tr>
                                
                                <td style="width:10%">
                                    <select 
                                        name="order_source[]" 
                                        id="order_source" 
                                        class="form-control selectpicker" 
                                        multiple 
                                        size="1" 
                                        data-selected-text-format="count"
                                        data-none-selected-text="0 selected source"
                                        data-count-selected-text="{0} selected sources"  
                                    >
                                        @foreach(\App\EcommerceModel\Branch::where('status', 1)->orderBy('name','asc')->get() as $b)
                                            <option value="{{$b->name}}"
                                                {{ isset($_GET['order_source']) && in_array($b->name, $_GET['order_source']) ? 'selected' : '' }}>
                                                {{$b->name}}
                                            </option>
                                        @endforeach
                                        <option value="Web">Web</option>
                                    </select>
                                </td>
                                <td style="width:11%">
                                    <select class="form-control" name="order_status">
                                        <option value="">Order Status</option>
                                        <option value="1" @if(isset($filter->order_status) && $filter->order_status == '1') selected="selected" @endif>Confirmed</option>
                                        <option value="2" @if(isset($filter->order_status) && $filter->order_status == '2') selected="selected" @endif>Open Date</option>
                                        <option value="Cancelled" @if(isset($filter->order_status) && $filter->order_status == 'Cancelled') selected="selected" @endif>Cancelled</option>
                                        <option value="Abandoned" @if(isset($filter->order_status) && $filter->order_status == 'Abandoned') selected="selected" @endif>Abandoned</option>
                                    </select>
                                </td>                                
                                <td style="width:14%">
                                    <input @if(isset($filter->start_date)) type="date" value="{{$filter->start_date}}" @else type="text" onfocus="(this.type='date')" @endif class="form-control" name="start_date" placeholder="Start Date (Order)">
                                </td>
                                <td style="width:14%">
                                    <input @if(isset($filter->end_date)) type="date" value="{{$filter->end_date}}" @else type="text" onfocus="(this.type='date')" @endif class="form-control" name="end_date" placeholder="End Date (Order)">
                                </td>
                                
                                <td style="width:20%"><input name="search" type="search" id="search" class="form-control"  placeholder="Order, Customer" value="{{ $filter->search }}">
                                </td>                                
                                <td align="left" style="">
                                    <div class="bd-highlight">
                                        <div class="dropdown d-inline">
                                            <button class="btn btn-secondary btn-sm dropdown-toggle" type="button" id="dropdownMenuButton" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                {{__('common.filters')}}
                                            </button>
                                            <div class="dropdown-menu">
                                                
                                                    <div class="form-group">
                                                        <label for="exampleDropdownFormEmail1">{{__('common.sort_by')}}</label>
                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" id="orderBy1" name="orderBy" class="custom-control-input" value="order_number" @if ($filter->orderBy == 'order_number') checked @endif>
                                                            <label class="custom-control-label" for="orderBy1">Order Number</label>
                                                        </div>
                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" id="orderBy2" name="orderBy" class="custom-control-input" value="customer_name" @if ($filter->orderBy == 'customer_name') checked @endif>
                                                            <label class="custom-control-label" for="orderBy2">Customer Name</label>
                                                        </div>
                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" id="orderBy3" name="orderBy" class="custom-control-input" value="date_needed" @if ($filter->orderBy == 'date_needed') checked @endif>
                                                            <label class="custom-control-label" for="orderBy3">Date Needed</label>
                                                        </div>
                                                    </div>
                                                    <div class="form-group">
                                                        <label for="exampleDropdownFormEmail1">{{__('common.sort_order')}}</label>
                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" id="sortByAsc" name="sortBy" class="custom-control-input" value="asc" @if ($filter->sortBy == 'asc') checked @endif>
                                                            <label class="custom-control-label" for="sortByAsc">{{__('common.ascending')}}</label>
                                                        </div>

                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" id="sortByDesc" name="sortBy" class="custom-control-input" value="desc"  @if ($filter->sortBy == 'desc') checked @endif>
                                                            <label class="custom-control-label" for="sortByDesc">{{__('common.descending')}}</label>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="form-group">
                                                        <div class="custom-control custom-checkbox">
                                                            <input type="checkbox" id="showDeleted" name="showDeleted" class="custom-control-input" @if ($filter->showDeleted) checked @endif>
                                                            <label class="custom-control-label" for="showDeleted">{{__('common.show_deleted')}}</label>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="form-group">
                                                        <div class="custom-control custom-checkbox">
                                                            <input type="checkbox" id="unread" name="unread" class="custom-control-input" @if (request('unread') && request('unread') == 'on') checked @endif>
                                                            <label class="custom-control-label" for="unread">View all unread transaction</label>
                                                        </div>
                                                    </div>
                                                    <div class="form-group mg-b-40">
                                                        <label class="d-block">{{__('common.item_displayed')}}</label>
                                                        <input id="displaySize" type="text" class="js-range-slider" name="perPage" value="{{ $filter->perPage }}"/>
                                                    </div>
                                                    <button style="display:none;" id="filter" type="button" class="btn btn-sm btn-primary">{{__('common.apply_filters')}}</button>
                                               
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="d-flex ml-2">
                                    <input type="submit" class="btn-sm btn btn-success mr-2" value="Search">
                                    <a href="{{ route('sales-transaction.index') }}" class="btn-sm btn btn-info">Reset</a>
                                </td>
                            </tr>
                            <tr>
                                <td style="width:11%">
                                    <select class="form-control" name="delivery_type">
                                        <option value="">Delivery Type</option>
                                        <option value="Store Pickup" @if(isset($filter->delivery_type) && $filter->delivery_type == 'Store Pickup') selected="selected" @endif>Store Pickup</option>
                                        <option value="Door to door delivery" @if(isset($filter->delivery_type) && $filter->delivery_type == 'Door to door delivery') selected="selected" @endif>Door to door delivery</option>
                                    </select>
                                </td>   
                                <td style="width:16%">
                                    <input @if(isset($filter->dn_start_date)) type="date" value="{{$filter->dn_start_date}}" @else type="text" onfocus="(this.type='date')" @endif class="form-control" name="dn_start_date" placeholder="Start Date (Date Needed)">
                                </td>
                                <td style="width:16%">
                                    <input @if(isset($filter->dn_end_date)) type="date" value="{{$filter->dn_end_date}}" @else type="text" onfocus="(this.type='date')" @endif class="form-control" name="dn_end_date" placeholder="End Date (Date Needed)">
                                </td>
                                <td style="width:16%">
                                    <select 
                                        name="delivery_address[]" 
                                        id="delivery_address" 
                                        class="form-control selectpicker" 
                                        multiple 
                                        size="1"
                                        data-none-selected-text="0 selected delivery address"
                                        data-selected-text-format="count"
                                        data-count-selected-text="{0} selected delivery addresses"
                                    >
                                        <option value="" disabled>Delivery Address</option>
                                        @foreach(\App\EcommerceModel\Branch::where('status', 1)->orderBy('name','asc')->get() as $b)
                                            <option value="{{$b->name}}" {{ isset($_GET['delivery_address']) && in_array($b->name, $_GET['delivery_address']) ? 'selected' : '' }}>{{$b->name}}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <button id="bulk-delete-btn" type="button" class="btn btn-danger d-none" data-toggle="modal" data-target="#confirmDeleteModal">
                                        Delete Selected
                                    </button>
                                </td>
                            </tr>
                        </table>
                         </form>
                        

                        <div class="ml-auto bd-highlight mg-t-10" style="display:none;">
                            <form class="form-inline" id="searchForm">
                                <div class="search-form mg-b-5">
                                    <input name="search" type="search" id="search" class="form-control"  placeholder="Order # or Customer" value="{{ $filter->search }}">
                                    <button class="btn filter" type="button" id="btnSearch"><i data-feather="search"></i></button>
                                </div>
                            </form>
                        </div>

                    </div>
                </div>
            </div>
            <!-- End Filters -->


            <!-- Start Pages -->
            <div class="col-md-12">
                <div class="table-list mg-b-10" style="overflow: auto">
                    <div class="table-responsive-lg">
                        <table class="table mg-b-0 table-light table-hover table-striped">
                            <thead>
                            <tr>
                                <th>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="checkbox_all">
                                        <label class="custom-control-label" for="checkbox_all"></label>
                                    </div>
                                </th>
                                <th>Order Number</th>
                                <th>Customer</th>
                                <th>Ordered By</th>
                                <th>Source</th>
                                <th>Delivery Address</th>
                                <th>Order Date</th>
                                <th>Date Needed</th>
                                <th>Delivery Type</th>
                                <th>Order Status</th>
                                <th style="display:none;">Payment Type</th>
                                <th>Payment Status</th>
                                <th>is Confirmed</th>
                                <th>Amount</th>
                                <th>Balance</th>
                                <th>Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($sales as $sale)

                                @php
                                    $date_needed = $sale->items->first();
                                    $dateneeded = '';
                                    $payment_types = '';
                                    $locationed = '';
                                    if(!empty($date_needed)){
                                        $dateneeded = date('Y-m-d H:i A',strtotime($date_needed->delivery_date));
                                    }
                                    if(!empty($sale->payments)){
                                        $ptype = $sale->payments->unique('payment_type');
                                        foreach($ptype as $p){
                                            $payment_types .= $p->payment_type.",";
                                        }
                                    }
                                    if($sale->delivery_type == 'Door to door delivery'){
                                        $locationed = $sale->customer_location;
                                    }
                                    if($sale->delivery_type == 'Store Pickup'){
                                        $locationed = $sale->outlet;
                                    }

                                    $is_allowed_delivered = 1;
                                    if($dateneeded > date('Y-m-d H:i:s')){
                                        $is_allowed_delivered = 1;
                                    }
                                    if ($dateneeded != '') {
                                        $dateneeded = \Carbon\Carbon::parse($date_needed->delivery_date)->format('Y-m-d g:i A');
                                    }
                                @endphp
                                @php
                                $use = \App\EcommerceModel\SalesHeader::find($sale->id);
                                @endphp
                                <tr style="height:30px; @if($sale->trashed()) background-color:#FFA07A; @elseif($sale->for_deletion == 1) background-color:yellow; @endif">
                                    <td>
                                        <div class="custom-control custom-checkbox">
                                            <input type="checkbox" class="custom-control-input cb" id="cb{{ $sale->id }}" {{ $sale->isConfirm == 1 ? 'disabled' : '' }}>
                                            <label class="custom-control-label" for="cb{{ $sale->id }}"></label>
                                        </div>
                                    </td>
                                    <th class="{{ isUnreadTransaction($sale->id) ? 'font-weight-bold' : '' }}"> 
                                        <div @if($sale->trashed()) style="text-decoration:line-through;" @endif> 
                                            <a title="View Sales Summary" target="_blank" href="{{ route('sales-transaction.view',$sale->id) }}">{{$sale->order_number }}</a><br>
                                        </div>
                                    </th>
                                    <td class="{{ isUnreadTransaction($sale->id) ? 'font-weight-bold' : '' }}">
                                        {{ $sale?->singleContact?->contact_person ?? $sale->customer_name ?? $sale->contact_person }}
                                    </td>
                                    <td>{{ $sale->customer_name }}</td>
                                    <td>{{ $sale->order_source }}</td>
                                    <td>{{ $sale->delivery_type == 'Store Pickup' ? $sale->outlet : $sale->delivery_branch }}</td>
                                    <td>{{ \Carbon\Carbon::parse($sale->created_at)->format('Y-m-d g:i A') }}</td>
                                    <td>
                                        @if($sale->delivery_status <> 'Open Date')
                                            {{ $dateneeded }}
                                        @endif
                                    </td>
                                    <td>{{ $sale->delivery_type }}</td>
                                    <td style="font-size:11px;">
                                                @php
                                                    $addresses      = collect($sale->deliveryAddress ?? []);
                                                    $firstAddressId = data_get($sale, 'deliveryAddress.0.id');

                                                    $transactionStatus = strtoupper(trim((string) ($sale->status ?? '')));
                                                    $selectedOrderStatus = strtoupper(trim((string) request('order_status')));

                                                    $isCancelled = in_array($transactionStatus, ['CANCELLED', 'CANCELED'])
                                                        || in_array($selectedOrderStatus, ['CANCELLED', 'CANCELED']);

                                                    $isAbandoned = $transactionStatus === 'ABANDONED'
                                                        || $selectedOrderStatus === 'ABANDONED';

                                                    $addrStatusLinks = $addresses
                                                        ->map(function ($addr) use ($sale) {
                                                            $addressId = $addr->id ?? null;
                                                            if (!$addressId) return null;

                                                            $status = trim((string)($addr->delivery_status ?? $sale->delivery_status ?? ''));
                                                            $label  = $status !== '' ? $status : 'No status';

                                                            $href = url("admin/report/delivery_report/{$sale->id}/multiple/{$addressId}");

                                                            return '<a target="_blank" href="'.$href.'" class="text-blue-600 hover:underline">'.e($label).'</a>';
                                                        })
                                                        ->filter();
                                                @endphp

                                                @if ($isCancelled)
                                                    CANCELLED

                                                @elseif ($isAbandoned)
                                                    ABANDONED

                                                @else
                                                    @if ($addrStatusLinks->isNotEmpty())
                                                        {!! $addrStatusLinks->implode(',<br> ') !!}
                                                    @else
                                                        @php
                                                            $displayStatus = trim((string) ($sale->delivery_status ?? ''));
                                                            $displayStatus = $displayStatus !== '' ? $displayStatus : 'No status';
                                                        @endphp

                                                        @if (!empty($sale->delivery_status) && $firstAddressId)
                                                            <a target="_blank"
                                                            href="{{ url("admin/report/delivery_report/{$sale->id}/multiple/{$firstAddressId}") }}"
                                                            class="text-blue-600 hover:underline">
                                                                {{ $displayStatus }}
                                                            </a>
                                                        @else
                                                            <a target="_blank"
                                                            href="{{ route('admin.report.delivery_report', ['id' => $sale->id]) }}"
                                                            class="text-blue-600 hover:underline">
                                                                {{ $displayStatus }}
                                                            </a>
                                                        @endif
                                                    @endif
                                                @endif
                                            </td>
                                    <td style="display:none;">{{ rtrim($payment_types,",") }}</td>
                                    <td>
                                        {{ $sale->Paymentadminstatus }} <a href="#" title="Pending payments" onclick="show_added_payments('{{$sale->id}}');"><span class="badge badge-info">{{$sale->Paymentspendingtotal}}</span></a>
                                    </td>
                                    <td align="center">
                                        @if($sale->isConfirm==1)
                                            <i data-feather="check-square"></i>
                                        @endif
                                    </td>
                                   @php
                                    /*
                                        Amount display rule:
                                        - net_amount is already the final order amount saved by the order summary.
                                        - It already includes delivery fee and applied discounts.
                                        - Do NOT add delivery_fee_amount again here, otherwise orders like:
                                          items 4,700 + delivery 300 = 5,000 will display as 5,300.
                                    */

                                    $gross    = (float) ($sale->gross_amount ?? 0);
                                    $delivery = (float) ($sale->delivery_fee_amount ?? 0);
                                    $net      = (float) ($sale->net_amount ?? 0);

                                    /*
                                        Use saved final amount first.
                                        Fallback is only for old records where net_amount is empty.
                                    */
                                    if ($net > 0) {
                                        $displayAmount = $net;
                                    } else {
                                        $orderNumber = strtoupper(trim((string) ($sale->order_number ?? '')));

                                        preg_match('/-([A-Z])$/', $orderNumber, $suffixMatch);
                                        $orderSuffix = $suffixMatch[1] ?? null;

                                        $isMultipleChild = !empty($orderSuffix);
                                        $isDiscountAllowedOnThisRow = !$isMultipleChild || $orderSuffix === 'A';

                                        $discount = $isDiscountAllowedOnThisRow
                                            ? (float) ($sale->discount_amount ?? 0)
                                            : 0;

                                        /*
                                            Old-record fallback:
                                            If gross is already populated, prefer gross minus discount.
                                            Only add delivery when gross is empty but delivery exists.
                                        */
                                        if ($gross > 0) {
                                            $displayAmount = max($gross - $discount, 0);
                                        } else {
                                            $displayAmount = max($delivery - $discount, 0);
                                        }
                                    }

                                    $paidAmount = (float) $sale->payments
                                        ->where('is_discount', '!=', 1)
                                        ->where('status', 'PAID')
                                        ->sum('amount');

                                    $displayBalance = strtoupper($sale->Paymentadminstatus ?? '') === 'PAID'
                                        ? 0
                                        : max($displayAmount - $paidAmount, 0);
                                @endphp

                                    <td>
                                        @if(\App\EcommerceModel\SalesPayment::check_if_has_added_payments($sale->id) == 1)
                                            <a href="javascript:;" onclick="show_added_payments('{{ $sale->id }}');">
                                                {{ number_format($displayAmount, 2) }}
                                            </a>
                                        @else
                                            {{ number_format($displayAmount, 2) }}
                                        @endif
                                    </td>

                                    <td>
                                        {{ number_format($displayBalance, 2) }}
                                    </td>
                                    <td width="10%">
                                        <!-- 10102 -->
                                         @php $forecasters = [3,13]; $forecasters = [13]; @endphp
                                        @if (
                                            auth()->user()->has_access_to_route('sales-transaction.restore') || 
                                            auth()->user()->has_access_to_route('sales-transaction.view') ||
                                            auth()->user()->has_access_to_route('sales-transaction.update') ||
                                            auth()->user()->has_access_to_route('sales-transaction.destroy') ||
                                            auth()->user()->has_access_to_route('sales-transaction.quick_update') ||
                                            auth()->user()->has_access_to_route('sales-transaction.view_payment') || 
                                            auth()->user()->has_access_to_route('payment.add.store') 
                                        )
                                            <nav class="nav table-options">
                                                @if($sale->trashed())
                                                    @if (auth()->user()->has_access_to_route('sales-transaction.restore'))
                                                        <nav class="nav table-options">
                                                            <a class="nav-link" href="{{route('sales-transaction.restore', $sale->id)}}" title="Restore this Sales Transaction"><i data-feather="rotate-ccw"></i></a>
                                                        </nav>
                                                    @endif
                                                @else


                                                    <div class="nav-item dropdown">
                                                        <a class="nav-link" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                            <i data-feather="eye"></i>
                                                        </a>
                                                        <div class="dropdown-menu dropdown-menu-right">
                                                            <a class="dropdown-item" title="View Sales Summary" target="_blank" href="{{ route('sales-transaction.view',$sale->id) }}">View Sales Summary</a>

                                                            @if (auth()->user()->has_access_to_route('sales-transaction.update'))
                                                                <a class="dropdown-item" href="#" data-toggle="modal" data-target="#transaction-status-modal"
                                                                    data-id="{{ $sale->id }}" data-order="{{ $sale->order_number }}"
                                                                    data-status="{{ strtoupper(trim((string) $sale->status)) }}">
                                                                    Update Transaction Status
                                                                </a>
                                                            @endif
                                                            
                                                                
                                                                @if (
                                                                        auth()->user()->has_access_to_route('sales-transaction.update') ||
                                                                        auth()->user()->is_an_admin() ||
                                                                        auth()->user()->is_supervisor()
                                                                    ) 
                                                                        <a class="dropdown-item" href="{{ route('sales.update_details',$sale->id) }}" title="Update Sales Details & Items">
                                                                            Update Sales Details
                                                                        </a> 
                                                                    @endif
   
                                                                @if($sale->isConfirm != 1)
                                                                    @if(auth()->user()->has_access_to_route('sales.confirm.order'))
                                                                    <a class="dropdown-item"  href="javascript:void(0);" onclick="confirm_order({{$sale->id}},'{{ number_format((\App\EcommerceModel\SalesHeader::balance($sale->id)),2) }}');" title="Confirm Order" >Confirm Order</a>
                                                                    @endif
                                                                @endif
                                                                @if($dateneeded > date('Y-m-d H:i:s') && auth()->user()->has_access_to_route('sales-transaction.destroy'))
                                                                <hr class="dropdown-divider">    
                                                                <a class="dropdown-item text-danger" href="javascript:void(0)" onclick="delete_sales({{$sale->id}},'{{$sale->order_number}}')" title="Delete Transaction">Delete</a>
                                                                @endif
                                                            
                                                        </div>
                                                    </div>
                                                    @if ($sale->status !== 'CANCELLED')
                                                    @if (true)
                                                    @if (
                                                        auth()->user()->has_access_to_route('sales-transaction.view_payment') || 
                                                        (canAddPayment($sale) && auth()->user()->has_access_to_route('payment.add.store')) ||
                                                        ($dateneeded > date('Y-m-d H:i:s') && (auth()->user()->role_id == 2 || auth()->user()->role_id == 1 || auth()->user()->role_id == 3)) ||
                                                        $sale->status == 'UNPAID'
                                                    )
                                                    <div class="nav-item dropdown">
                                                        <a class="nav-link" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                            <i data-feather="credit-card"></i>
                                                        </a>
                                                        <div class="dropdown-menu dropdown-menu-right">
                                                            @if($sale->status == 'UNPAID')
                                                                <a class="dropdown-item" data-toggle="modal" data-target="#prompt-change-status" title="Update Sales Transaction" data-id="{{$sale->id}}" data-status="PAID">Paid</a>

                                                            @endif

                                                                <a class="dropdown-item" style="display: none;" target="_blank" href="{{ route('sales-transaction.view_payment',$sale->id) }}" title="Show payment" data-id="{{$sale->id}}">Sales Payment</a>

                                                                @if(canAddPayment($sale) && auth()->user()->has_access_to_route('payment.add.store'))
                                                                    <a class="dropdown-item" href="javascript:;"
                                                                   onclick="addPayment(
                                                                            '{{ $sale->id }}',
                                                                            '{{ $displayBalance }}'
                                                                        );">
                                                                        Add Payment
                                                                    </a>
                                                                @endif

                                                                @if($dateneeded > date('Y-m-d H:i:s'))
                                                                    @if(auth()->user()->role_id == 2 || auth()->user()->role_id == 1 || auth()->user()->role_id == 3)
                                                                        <a class="dropdown-item" href="javascript:;" onclick="addDelFee({{$sale->id}},'{{$sale->order_number}}',{{$sale->delivery_fee_amount}});">Update Delivery Fee</a>
                                                                    @endif
                                                                @endif

                                                                @if (auth()->user()->has_access_to_route('sales-transaction.view_payment'))
                                                                <a class="dropdown-item" href="javascript:;" onclick="show_added_payments('{{$sale->id}}')">View Payments</a>
                                                                @endif

                                                                @if($sale->payment_type == 'xxxxxx')
                                                                <a class="dropdown-item" href="{{route('staff-edit-payment',$sale->id)}}">Update Sales Payment</a>
                                                                @endif



                                                        </div>
                                                    </div>
                                                    @endif
                                                    @endif
                                                    <div class="nav-item dropdown">
                                                        <a class="nav-link" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                            <i data-feather="truck"></i>
                                                        </a>
                                                        <div class="dropdown-menu dropdown-menu-right">
                                                            @if (auth()->user()->has_access_to_route('sales-transaction.quick_update') && ($sale->isConfirm == 1 || $sale->Paymentadminstatus == 'PAID'))
                                                                @php

                                                                    $dates = collect($sale->deliveryAddress ?? [])
                                                                        ->map(function ($addr) {
                                                                            $date = $addr->delivery_date ?? null;
                                                                            $time = $addr->delivery_time ?? '00:00';
                                                                            if (!$date) return null;

                                                                            // Parse with app timezone (set this in config/app.php)
                                                                            return \Carbon\Carbon::parse(trim($date.' '.$time), config('app.timezone'));
                                                                        })
                                                                        ->filter(); // remove nulls

                                                                    $dateneeded = $dates->map->format('M-d H:i')->implode(', ');

                                                                    $allPast = $dates->isNotEmpty()
                                                                        ? $dates->every(fn ($dt) => $dt->lt(\Carbon\Carbon::now(config('app.timezone'))))
                                                                        : true;

                                                                    
                                                                    $date_needed = $sale->items->first();

                                                                    $deliveryDate = $date_needed?->delivery_date;

                                                                    $isPast = true;

                                                                    if ($deliveryDate) {
                                                                        $isPast = \Carbon\Carbon::parse($deliveryDate)->isPast();
                                                                    }

                                                                @endphp

                                                                @if ((!$isPast || $sale->delivery_status == 'Open Date') && $sale->delivery_status != 'Delivered/Picked Up')
                                                                    <a class="dropdown-item"
                                                                    href="javascript:void(0);"
                                                                    onclick="change_delivery_status({{ $sale->id }}, {{ $is_allowed_delivered }})"
                                                                    title="Update Order Status"
                                                                    data-id="{{ $sale->id }}">
                                                                        Update Order Status
                                                                    </a>
                                                                @endif
                                                            @endif
                                                                <a class="dropdown-item" href="{{route('sales.print',$sale->HashOrderNumber)}}" target="_blank" >Print Delivery Receipt</a>
                                                                <a class="dropdown-item" href="javascript:void(0);" onclick="show_delivery_history({{$sale->id}})" title="Order History" data-id="{{$sale->id}}">Show Order Status History</a>
                                                            
                                                            @if (substr(strtolower($sale?->user?->email), 0, 8) == 'lydtemp_')
                                                                <a class="dropdown-item" href="{{route('confirmation',$sale?->HashOrderNumber)}}" target="_blank" title="View Guest Sales Summary" >Guest Sales Summary</a>
                                                            @endif
                                                            
                                                            @if (
                                                                    auth()->user()->has_access_to_route('sales-transaction.cancel') && 
                                                                    ($sale->status != 'CANCELLED' && $sale->status != 'ABANDONED') && 
                                                                   $sale->delivery_status != 'Delivered/Picked Up' && $displayBalance == $displayAmount
                                                                )
                                                                <a class="dropdown-item" href="javascript:void(0)" onclick="cancel_sales({{$sale->id}},'{{$sale->order_number}}')" title="Cancel Transaction">Cancel Transaction</a>
                                                            @endif

                                                            @if (auth()->user()->has_access_to_route('sales-transaction.destroy'))
                                                                <hr class="dropdown-divider">
                                                                <a class="dropdown-item text-danger" href="javascript:void(0)" onclick="delete_sales({{$sale->id}},'{{$sale->order_number}}')" title="Delete Transaction">Delete</a>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    @endif

                                                @endif
                                            </nav>
                                        @else
                                            <nav class="nav table-options">

                                                    <div class="nav-item dropdown">
                                                        <a class="nav-link" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                            <i data-feather="eye"></i>
                                                        </a>
                                                        <div class="dropdown-menu dropdown-menu-right">

                                                                <a class="dropdown-item" title="View Sales Summary" target="_blank" href="{{ route('sales-transaction.view',$sale->id) }}">View Sales Summary</a>
                                                                @if (auth()->user()->has_access_to_route('sales-transaction.view_payment'))
                                                                <a class="dropdown-item" href="javascript:;" onclick="show_added_payments('{{$sale->id}}')">View Payments</a>
                                                                @endif

                                                           
                                                        </div>
                                                    </div>
                                                   

                                            </nav>
                                        @endif

                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <th colspan="10" style="text-align: center;"> <p class="text-danger">No Sales Transaction found.</p></th>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <!-- End Pages -->
            <div class="col-md-6">
                <div class="mg-t-5">
                    @if ($sales->firstItem() == null)
                        <p class="tx-gray-400 tx-12 d-inline">{{__('common.showing_zero_items')}}</p>
                    @else
                        <p class="tx-gray-400 tx-12 d-inline">Showing {{ $sales->firstItem() }} to {{ $sales->lastItem() }} of {{ $sales->total() }} items</p>
                    @endif
                </div>
            </div>
            <div class="col-md-6">
                <div class="text-md-right float-md-right mg-t-5">
                    <div>
                        {{ $sales->appends((array) $filter)->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <form action="" id="posting_form" style="display:none;" method="post">
        @csrf
        <input type="text" id="pages" name="pages">
        <input type="text" id="status" name="status">
    </form>

    <!-- Bulk delete Modal -->
    <div class="modal fade" id="confirmDeleteModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
        <form id="bulkDeleteForm" action="{{ route('sales.bulk-delete') }}" method="POST">
            @csrf
            @method('DELETE')
            <input type="hidden" name="ids" id="selected_ids">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Deletion</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    Are you sure you want to delete the selected records?
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Yes, Delete</button>
                </div>
            </div>
        </form>
        </div>
    </div>
  

    <div class="modal effect-scale" id="prompt-delete" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form action="" id="frm_delete" method="POST">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="exampleModalCenterTitle">{{__('common.delete_confirmation_title')}}</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">

                            @csrf
                            @method('DELETE ')
                        <input type="hidden" name="id_delete" id="id_delete">
                        <p>Are you sure you want to delete this transaction no: <span id="delete_order_div"></span>?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-sm btn-danger" id="btnDelete">Yes, Delete</button>
                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-cancel" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form action="{{ route('sales-transaction.cancel') }}" id="frm_cancel" method="POST">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="exampleModalCenterTitle">{{__('common.cancel_confirmation_title')}}</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                            @csrf
                        <input type="hidden" name="id_cancel" id="id_cancel">
                        <p>Are you sure you want to cancel this transaction no: <span id="cancel_order_div"></span>?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-sm btn-danger" id="btnCancel">Yes, Cancel</button>
                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="modal effect-scale" id="transaction-status-modal" tabindex="-1" role="dialog" aria-labelledby="transaction-status-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <form method="POST" action="{{ route('sales-transaction.change.status') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="transaction-status-title">Update Transaction Status</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p>Transaction: <strong id="transaction-status-order"></strong></p>
                        <input type="hidden" name="sales_id" id="transaction-status-id">
                        <label for="transaction-status-select">Status</label>
                        <select class="form-control" name="status" id="transaction-status-select" required>
                            <option value="">Select a status</option>
                            <option value="ACTIVE">Active</option>
                            <option value="INACTIVE">Inactive</option>
                            <option value="CANCELLED">Cancelled</option>
                            <option value="ABANDONED">Abandoned</option>
                        </select>
                        <small class="form-text text-muted">This changes this transaction's status only; it does not send a cancellation email or update related transactions.</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Save Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-change-status" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">{{__('')}}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="editForm" method="POST" action="">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <input type="hidden" class="form-control" name="id" id="id">
                        <input type="hidden" class="form-control" name="status" id="editStatus">
                        <div class="form-group">
                            <label class="d-block">Payment source *</label>
                            <select id="payment_type" class="selectpicker mg-b-5" name="payment_type" data-style="btn btn-outline-light btn-md btn-block tx-left" title="- None -" data-width="100%">
                                <option value="Gift Certificate">Gift Certificate</option>
                                <option value="Credit Card">Credit Card</option>
                                <option value="Cash">Cash</option>
                            </select>
                            <p class="tx-10 text-danger" id="error">
                                <x-error-message inputName="payment_type" />
                            </p>
                        </div>
                        <div class="form-group">
                            <label class="d-block">Amount *</label>
                            <input type="text" class="form-control" name="amount" id="amount">
                            <p class="tx-10 text-danger" id="error">
                                <x-error-message inputName="amount" />
                            </p>
                        </div>
                        <div class="form-group">
                            <label class="d-block">Payment date *</label>
                            <input type="date" class="form-control" name="payment_date" id="payment_date">
                            <p class="tx-10 text-danger" id="error">
                                <x-error-message inputName="payment_date" />
                            </p>
                        </div>
                        <div class="form-group">
                            <label class="d-block">Receipt number *</label>
                            <input type="text" class="form-control" name="receipt_number" id="receipt_number">
                            <p class="tx-10 text-danger" id="error">
                                <x-error-message inputName="receipt_number" />
                            </p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-sm btn-primary">Update</button>
                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-change-delivery-status" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Order Status</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="dd_form" method="POST" action="{{route('sales-transaction.delivery_status')}}" enctype="multipart/form-data">
                    @csrf
                    @method('POST')
                    <div class="modal-body">
                        {{-- <div class="form-group" id="deliveries_lists_div">
                            <label for="deliveries_lists">Deliveries</label>
                            <select id="deliveries_lists" class="form-control mg-b-5" name="deliveries_lists"  data-width="100%">
                            </select>
                            <p class="tx-10 text-danger" id="error">
                                <x-error-message inputName="deliveries_lists" />
                            </p>
                        </div> --}}
                        <div class="form-group">
                            <label for="delivery_status">Status</label>
                            <select id="delivery_status" class="form-control mg-b-5" name="delivery_status"  data-width="100%" required="required">
                                <option value="">- Select -</option>
                                @if (!isDispatcher())
                                <option value="Open Date">Open Date</option>
                                <option value="Scheduled for Processing">Scheduled for Processing</option>
                                <option value="Processing">Processing</option>
                                @endif
                                <option value="In Transit">In Transit</option>
                                @if (!isDispatcher())
                                <option value="Delivered/Picked Up">Delivered/Picked Up</option>
                                <option value="Returned/Rejected">Returned/Rejected</option>
                                @endif
                            </select>
                            <p class="tx-10 text-danger" id="error">
                                <x-error-message inputName="delivery_status" />
                            </p>
                        </div>
                        <div class="form-group" style="display:none;" id="delivered_by_div">
                            <label for="delivered_by">Delivered by:</label>
                            <select name="delivered_by" id="delivered_by" class="form-control">
                                <option value="">- Select -</option>
                                @foreach(\App\Models\User::where('is_active', 1)->where('role_id', 15)->get() as $driver)
                                    <option value="{{ $driver->id }}">{{ $driver->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="delivery_status">Remarks</label>
                            <textarea name="del_remarks" required="required" class="form-control" id="del_remarks" cols="30" rows="4"></textarea>
                        </div>
                        <div class="form-group">
                            <label for="image">Attachment</label>
                            <input type="file" name="image[]" class="form-control" id="image" multiple>
                        </div>
                        <div class="form-group">
                            <div id="view_image"></div>

                            {{-- <a href="" target="_blank" id="view_image" style="display: none;">
                                <img id="del_image" src="" alt="Delivery Image" style="max-width: 200px; display: none;">
                            </a> --}}
                        </div>
                    </div>
                    <input type="hidden" id="del_id" name="del_id" value="">
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-sm btn-primary" id="updateDeliveryStatusBtn">Update</button>
                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-print-receipt-delivery" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">View Receipt</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div id="dd_form" method="POST" action="">
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="preint-receipt-delivert-select">Status</label>
                            <select id="preint-receipt-delivert-select" class="form-control mg-b-5" name="address"  data-width="100%" required="required">
                                <option value="">- Select -</option>
                            </select>

                            <p>Select the address to print the delivery receipt.</p>
                        </div>
                    </div>
                    <input type="hidden" id="sale_id">
                    <div class="modal-footer">
                        <button type="button" 
                                class="btn btn-sm btn-primary" 
                                id="printDeliveryBtn" 
                                data-url-template="{{ url('admin/report/delivery_report') }}/:id/multiple/:address">
                            View
                        </button>

                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <div class="modal effect-scale" id="prompt-multiple-delete" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">{{__('common.delete_mutiple_confirmation_title')}}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    {{__('common.delete_mutiple_confirmation')}}
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-danger" id="btnDeleteMultiple">Yes, Delete</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-confirm-order" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form method="post" action="{{route('sales.confirm.order')}}" id="confirm_order_form">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="exampleModalCenterTitle">Confirm Order</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        @csrf
                        <p>
                            This order still has balance of &#8369; <span id="confirm_order_amount"></span>.
                            Please enter the details of this confirmation:
                        </p>
                        <input type="hidden" name="confirm_order_id" id="confirm_order_id">
                        <textarea name="confirm_order_remarks" id="confirm_order_remarks" class="form-control" cols="60" rows="4"></textarea>

                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-sm btn-danger" id="confirmOrderBtn">Yes, Confirm</button>
                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-no-selected" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">{{__('common.no_selected_title')}}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p>{{__('common.no_selected')}}</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-add-delfee" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form action="{{route('admin.sales.update_deliveryfee')}}" method="post" id="add_delfee_form">
                @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Add Delivery Fee</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="delfee_sales_id" id="delfee_sales_id">
                    <p>Enter Delivery Fee for order#: <span id="delfee_order"></span></p>
                    <input type="number" name="delfee" id="delfee" min="0" step="0.01" value="0.00">
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-sm btn-success" id="addDelfeeBtn">Submit Delivery Fee</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                </div>
            </div>
            </form>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-add-payment" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Add Payment</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form autocomplete="off" action="{{ route('payment.add.store') }}" method="post" enctype="multipart/form-data" id="add_payment_form">
                @csrf

                    <div class="modal-body">
                        <div class="modal-body">
                            <div class="form-group">
                                <label class="d-block">Mode of Payment *</label>
                                <select required class="custom-select" name="pamenty_mode" id="mode_of_payment">
                                    <option value="">-Select -</option> 
                                    @foreach (\App\EcommerceModel\SalesPayment::get_types() as $pm)
                                        @php $allowed = explode(',', auth()->user()->allowed_payments); @endphp
                                        @if (auth()->user()->user_role->name === 'Cashier' && !in_array($pm, $allowed))
                                            @continue
                                        @endif
                                        <option value="{{ $pm }}">{{ $pm }}</option>
                                    @endforeach    
                                </select>
                                <input type="hidden" id="sales_header_id" name="sales_header_id">
                            </div>
                            <div class="form-group" id="cashdiv">
                                <label class="d-block">Reference # </label>
                                <input type="text" class="form-control" name="ref_no" id="ref_no">
                            </div>
                            <div class="form-group">
                                <label class="d-block">Payment Date *</label>
                                <input required 
                                        type="date" name="payment_dt" class="form-control" id="payment_dt" placeholder="Choose date" value="{{ old('date') }}">
                                <x-error-message inputName="payment_dt" />
                            </div>
                            <div class="form-group">
                                <label class="d-block">Amount *</label>
                                <input required type="number" step="0.01" value="0.00" class="form-control text-right" name="amount" id="payment_amount">
                            </div>
                            <div class="form-group">
                                <label class="d-block">Remarks</label>
                                <textarea name="payment_remark" class="form-control" id="payment_remark" cols="30" rows="4"></textarea>                              
                            </div>
                            <div class="form-group">
                                <label class="d-block">Attachment</label>
                                <input  type="file" class="form-control text-right" name="payment_attachment" id="payment_attachment">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-sm btn-primary" id="addPaymentBtn">Submit</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-show-added-payments" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Added Payments</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    @if (auth()->user()->has_access_to_route('sales-transaction.view_payment'))
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <th>Reference #</th>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Attachment</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Action</th>
                            </thead>
                            <tbody id="added_payments_tbl">

                            </tbody>
                        </table>
                    </div>
                    @else
                        <div class="alert alert-danger">You do not have permission to view this content. Please contact your administrator.</div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal effect-scale" id="prompt-show-delivery-history" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Delivery History</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Remarks</th>
                                <th>Delivered By</th>
                                <th>Attachment</th>
                            </thead>
                            <tbody id="delivery_history_tbl">

                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal effect-scale" id="prompt-confirm-payment-approval" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form method="post" action="{{route('approve_payment')}}" enctype="multipart/form-data" id="confirm_form">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="exampleModalCenterTitle">Confirm Payment Approval</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        @csrf
                    
                        <p>
                            Please enter payment confirmation remarks:
                        </p>
                        <input type="hidden" name="confirm_payment_id" id="confirm_payment_id">

                        <textarea name="confirm_payment_remarks" id="confirm_payment_remarks" class="form-control" cols="60" rows="4"></textarea>

                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-sm btn-danger" id="confirmBtn">Yes, Confirm</button>
                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    

@endsection

@section('pagejs')
    <script src="{{ asset('lib/bselect/dist/js/bootstrap-select.js') }}"></script>
    <script src="{{ asset('lib/bselect/dist/js/i18n/defaults-en_US.js') }}"></script>
    <script src="{{ asset('lib/ion-rangeslider/js/ion.rangeSlider.min.js') }}"></script>
    <script src="{{ asset('lib/jqueryui/jquery-ui.min.js') }}"></script>
    <script src="{{ asset('lib/jqueryui/jquery-ui.min.js') }}"></script>
    <script>
        $("#confirm_form").submit(function(e){
            const btn = document.getElementById('confirmBtn');
            btn.disabled = true;
            btn.innerText = 'Confirming...';
        });
        $("#confirm_order_form").submit(function(e){
            const btn = document.getElementById('confirmOrderBtn');
            btn.disabled = true;
            btn.innerText = 'Confirming...';
        });
        $("#frm_delete").submit(function(e){
            const btn = document.getElementById('btnDelete');
            btn.disabled = true;
            btn.innerText = 'Deleting...';
        });
        $("#add_payment_form").submit(function(e){
            const btn = document.getElementById('addPaymentBtn');
            btn.disabled = true;
            btn.innerText = 'Submitting...';
        });
        $("#add_delfee_form").submit(function(e){
            const btn = document.getElementById('addDelfeeBtn');
            btn.disabled = true;
            btn.innerText = 'Submitting...';
        });
        $("#dd_form").submit(function(e){
            const btn = document.getElementById('updateDeliveryStatusBtn');
            btn.disabled = true;
            btn.innerText = 'Updating...';
        });
        //var dateToday = new Date();
        $(function(){
            'use strict'

            $('#payment_dt').datepicker({
                //minDate: dateToday,
                dateFormat: 'yy-mm-dd',
            });
        });
    </script>

    <script>
        let listingUrl = "{{ route('sales-transaction.index') }}";
        let searchType = "{{ $searchType }}";
    </script>

    <script src="{{ asset('js/listing.js') }}"></script>
@endsection

@section('customjs')
    <script>
        window.base_url = @json(config('app.url'));
    </script>
    <script>

        function ui_add_product(x){    
            $('#ui_total_new').val(parseInt($('#ui_total_new').val())+1);
            var y = parseInt($('.uia_tr').length)+1;
         
            var i = x.split("|");
            var pael = '&nbsp;<input type="hidden" value="0" name="uia_paella'+y+'" id="uia_paella'+y+'">';
            if(parseFloat(i[2]) > 0){
                var pael = '<input type="checkbox" onchange="ui_change_qty(\'uia\','+y+');" value="'+i[2]+'" name="uia_paella'+y+'" id="uia_paella'+y+'"> '+addCommas(parseFloat(i[2]).toFixed(2));
            }
            var s = '<tr id="ui_tr'+y+'" class="uia_tr">'+
                '<td><a href="#" class="btn btn-xs btn-danger" onclick="ui_removeitem(\'ui_tr'+y+'\');">x</a></td>'+
                '<td>'+i[0]+'<input name="uia_product'+y+'" value="'+i[3]+'" type="hidden"></td>'+
                '<td>'+
                    '<input type="number" onchange="ui_change_qty(\'uia\','+y+');" class="form-control" title="'+y+'" name="uia_qty'+y+'" min="0" id="uia_qty'+y+'" value="1">'+
                '</td>'+
                '<td>'+
                    pael+
                '</td>'+   
                '<td>'+
                    ''+addCommas(parseFloat(i[1]).toFixed(2))+''+
                    '<input type="hidden" name="uia_price'+y+'" id="uia_price'+y+'" value="'+i[1]+'">'+
                '</td> '+
                '<td>'+
                    '<span id="uia_total'+y+'">'+addCommas(parseFloat(i[1]).toFixed(2))+'</span>'+
                    '<input type="hidden" name="uia_subtotal'+y+'" id="uia_subtotal'+y+'" value="'+i[1]+'">'+
                '</td>'+ 
            '</tr>';
            $('#ui_body').append(s);
        }

        function ui_removeitem(tr){
            var txt;
            var r = confirm("Are you sure you want to remove this item?");
            if (r == true) {
              $('#uia_product'+tr).remove();
              $('#'+tr).remove();
            }
            
        }

        function ui_change_qty(i,x){
            var qty = $('#'+i+'_qty'+x).val();
            var price = $('#'+i+'_price'+x).val();
            var paella = 0;
            if($('#'+i+'_paella'+x).is(':checked')){
                paella = $('#'+i+'_paella'+x).val();
            }
            var subtotal = parseFloat(parseFloat(qty) * parseFloat(price)) + parseFloat(parseFloat(paella) * parseFloat(qty));
            $('#'+i+'_total'+x).html(addCommas(parseFloat(subtotal).toFixed(2)));
        }
        
        function confirm_order(x,y){
            $('#confirm_order_amount').html(y);
            $('#confirm_order_id').val(x);
            $('#prompt-confirm-order').modal('show');
        }

        function confirm_sales_payment(x,paytype,payref){
            $('#confirm_payment_id').val(x);
            if(paytype=='IPAY'){
                $('.ccard').show();
            }else{
                $('.ccard').hide();
            }
            $('#prompt-confirm-payment-approval').modal('show');
        }


        function delete_sales(x,order_number){
            $('#frm_delete').attr('action',"{{route('sales-transaction.destroy',"x")}}");
            $('#id_delete').val(x);
            $('#delete_order_div').html(order_number);
            $('#prompt-delete').modal('show');
        }

        function cancel_sales(x,order_number){
            $('#id_cancel').val(x);
            $('#cancel_order_div').html(order_number);
            $('#prompt-cancel').modal('show');
        }

        function addPayment(id,balance){
            $('#prompt-add-payment').modal('show');
            $('#sales_header_id').val(id);

            $('#mode_of_payment').val('').trigger('change');
            $('#ref_no').val('');
            $('#payment_dt').val('');
            $('#payment_remark').val('');
            $('#payment_attachment').val('').trigger('change');

            $("#payment_amount").attr({
                "max" : balance
            });
        }
        function addDelFee(id,order,delf){
            // alert(delf);
            $('#delfee_order').html(order);
            $('#delfee_sales_id').val(id);
            $('#delfee').val(delf);
            $('#prompt-add-delfee').modal('show');
        }

        function show_added_payments(id){
            $.ajax({
                type: "GET",
                url: "{{ route('display.added-payments') }}",
                data: { id : id },
                success: function( response ) {
                    $('#added_payments_tbl').html(response);
                    $('#prompt-show-added-payments').modal('show');
                }
            });
        }

        function show_delivery_history(id){
            $.ajax({
                type: "GET",
                url: "{{ route('display.delivery-history') }}",
                data: { id : id },
                success: function( response ) {
                    $('#delivery_history_tbl').html(response);
                    $('#prompt-show-delivery-history').modal('show');
                }
            });
        }

        function post_form(id,status,pages){

            $('#posting_form').attr('action',id);
            $('#pages').val(pages);
            $('#status').val(status);
            $('#posting_form').submit();
        }

        $(".js-range-slider").ionRangeSlider({
            grid: true,
            from: selected,
            values: perPage
        });

        function toggleDeleteButton() {
            if ($('.cb:checked').length > 0) {
                $('#bulk-delete-btn').removeClass('d-none');
            } else {
                $('#bulk-delete-btn').addClass('d-none');
            }
        }

        // Show/hide delete button on individual checkbox click
        $(document).on('click', '.cb', function() {
            toggleDeleteButton();

            // Update header checkbox
            $('#checkbox_all').prop('checked', $('.cb:checked').length === $('.cb').length);
        });

        $(document).on('click', '.cb', function () {
            const totalEnabled = $('.cb:enabled').length;
            const totalChecked = $('.cb:enabled:checked').length;

            $('#checkbox_all').prop('checked', totalEnabled === totalChecked);
            toggleDeleteButton();
        });
        
        // When "select all" is clicked
        $('#checkbox_all').on('click', function() {
            $('.cb').each(function() {
                if (!$(this).is(':disabled')) {
                    $(this).prop('checked', $('#checkbox_all').is(':checked'));
                }
            });
            toggleDeleteButton();
        });

        // On modal open, collect selected IDs
        $('#bulk-delete-btn').on('click', function () {
            let ids = $('.cb:checked').map(function () {
                return $(this).attr('id').replace('cb', '');
            }).get();

            $('#selected_ids').val(ids.join(','));
        });

        $('#transaction-status-modal').on('show.bs.modal', function (e) {
            let trigger = $(e.relatedTarget);
            $('#transaction-status-id').val(trigger.data('id'));
            $('#transaction-status-order').text(trigger.data('order'));
            $('#transaction-status-select').val(trigger.data('status'));
        });

        $('#prompt-change-status').on('show.bs.modal', function (e) {
            //get data-id attribute of the clicked element
            let sales = e.relatedTarget;
            let salesId = $(sales).data('id');
            let salesStatus = $(sales).data('status');
            let formAction = "{{ route('sales-transaction.quick_update', 0) }}".split('/');
            formAction.pop();
            let editFormAction = formAction.join('/') + "/" + salesId;
            $('#editForm').attr('action', editFormAction);
            $('#id').val(salesId);
            $('#editStatus').val(salesStatus);

        });

        function change_delivery_status(id,is_allowed_delivered){

            if(is_allowed_delivered == 0){
                $("#delivery_status option[value='Delivered/Picked Up']").each(function() {
                    $(this).remove();
                });
          
            }
            else{
                @if (isDispatcher())
                $("#delivery_status").val('In Transit').trigger('change');
                @else
                var optionExists = ($("#delivery_status option[value='Delivered/Picked Up']").length > 0);
                if(!optionExists){
                    $("#delivery_status").append(new Option("Delivered/Picked Up", "Delivered/Picked Up"));
                }
                @endif
            }
            $('#prompt-change-delivery-status').modal('show');
            $('#del_id').val(id);

            // $('#btnChangeDeliveryStatus').on('click', function() {
            //     let sales = $('#delivery_status').val();
            //     post_form("{{route('sales-transaction.delivery_status')}}",sales,id)
            // });

            $('#view_image').hide().empty();
            $('#del_remarks').val('');
            $('#delivered_by').val('');
            $('#delivery_status').val('').trigger('change');

            $.ajax({
                type: "GET",
                url: "{{ route('show.delivery-status', [':id']) }}".replace(':id', id),
                success: function(response) {
                    setDeliveryStatus(response.status.status); 
                    $('#del_remarks').val(response.status.remarks || '');

                    if (response.status.images) {
                        const images = response.status.images;

                        let imgHtml = '';
                        images.forEach(function(img) {
                            const src = window.base_url + '/images/proof-of-delivery/' + img.image;
                            imgHtml += '<a href="' + src + '" target="_blank" style="margin-right: 10px;">' +
                                       '<img src="' + src + '" alt="Delivery Image" style="max-width: 100px; margin-top: 5px;">' +
                                       '</a>';
                        });

                        $('#view_image').html(imgHtml).show();
                    }

                    if (response.status.delivered_by) {
                        $('#delivered_by').val(response.status.delivered_by);
                        $('#delivered_by_div').show();
                    } else {
                        $('#delivered_by').val('');
                        $('#delivered_by_div').hide();
                    }

                    // deliveries dropdown (unchanged)
                    if (response.deliveries && response.deliveries.length > 0) {
                    $('#deliveries_lists_div').show();
                    $('#deliveries_lists').empty().append('<option value="">- Select -</option>');
                    response.deliveries.forEach(function (delivery, index) {
                        const label = `Address ${index + 1}: ${delivery.address} (${delivery.location})`;
                        $('#deliveries_lists').append('<option value="' + delivery.id + '">' + label + '</option>');
                    });
                    $('#deliveries_lists').prop('required', true);
                    } else {
                    $('#deliveries_lists_div').hide();
                    $('#deliveries_lists').prop('required', false);
                    }
                }
            });

        }

        function setDeliveryStatus(raw) {
            const $sel = $('#delivery_status');
            if (!raw) return;

            // Normalize incoming value
            const norm = String(raw).trim().toLowerCase();
            const map = {
                'open date': 'Open Date',
                'scheduled for processing': 'Scheduled for Processing',
                'processing': 'Processing',
                'in transit': 'In Transit',
                'delivered/picked up': 'Delivered/Picked Up',
                'returned/rejected': 'Returned/Rejected',
            };
            const target = map[norm] ?? String(raw).trim();

            // Find by value or text
            let $opt = $sel.find('option').filter(function () {
                return $(this).val().trim() === target || $(this).text().trim() === target;
            }).first();

            // If option doesn't exist (e.g., dispatcher role), append it so .val() will work
            if ($opt.length === 0) {
                $opt = $(new Option(target, target));
                $sel.append($opt);
            }

            $sel.val($opt.val()).trigger('change'); // needed for Select2 / bootstrap-select
        }

        $('#delivery_status').change(function(){
            if($(this).val() == 'In Transit'){
                $('#delivered_by_div').show();
            }
            else{
                $('#delivered_by_div').hide();
            }
        })

        $('#mode_of_payment').change(function(){
            var req_attached = ['Bank Deposit','Check Payment','Gcash','Online Bank Transfer'];
            /*
            if($(this).val() == 'Cash'){
                $('#cashdiv').hide();
                $("#ref_no").prop('required',false);
            }
            else{
                $('#cashdiv').show();
                $("#ref_no").prop('required',true);
            }
            */

            if($(this).val() == 'COD'){
                $("#ref_no").prop('required',false);
                $("#payment_dt").prop('required',false);                
                $("#payment_amount").attr({
                    "readonly" : "readonly",
                    "value" : $("#payment_amount").attr('max')
                });
            }
            else{
                
                //$("#ref_no").prop('required',true);
                $("#payment_dt").prop('required',true);
                $("#payment_amount").attr({
                    "readonly" : false,
                    "value" : 0.00
                });
            }

            if($.inArray($(this).val(), req_attached) !== -1){
                //alert('required');
                $("#payment_attachment").prop('required',true);                
            }
            else{
                //alert('not required');
                $("#payment_attachment").prop('required',false);    
            }
        })

        function addCommas(nStr){
            nStr += '';
            x = nStr.split('.');
            x1 = x[0];
            x2 = x.length > 1 ? '.' + x[1] : '';
            var rgx = /(\d+)(\d{3})/;
            while (rgx.test(x1)) {
                x1 = x1.replace(rgx, '$1' + ',' + '$2');
            }
            return x1 + x2;
        }


        $('.printReceipt').on('click', function () {
            const addresses = $(this).data('addresses');
            const $select = $('#preint-receipt-delivert-select');
            const sale_id = $(this).data('saleid');

            // Clear 
            $select.find('option:not(:first)').remove();

            // Populate new options
            if (Array.isArray(addresses)) {
                addresses.forEach((item, index) => {
                    const label = `Address ${index + 1}: ${item.address} (${item.location})`;
                    const option = new Option(label, item.id);
                    $select.append(option);
                });
            }

            $select.trigger('change.select2');

            $('#sale_id').val(sale_id);

            // Show modal
            $('#prompt-print-receipt-delivery').modal('show');
        });

        $('#printDeliveryBtn').on('click', function (e) {
            e.preventDefault();

            const $select = $('#preint-receipt-delivert-select');
            const selectedOption = $select.find('option:selected');

            const id = selectedOption.val();
            const address = selectedOption.text();
            const baseUrl = $(this).data('url-template');
            const saleid = $('#sale_id').val();

            if (!id || id === "") {
                alert("Please select an address.");
                return;
            }

            const encodedAddress = encodeURIComponent(id);

            // Construct the full URL
            const fullUrl = baseUrl
                .replace(':id', saleid)
                .replace(':address', encodedAddress);

            // Open in new tab
            window.open(fullUrl, '_blank');
        });


    </script>



@endsection
