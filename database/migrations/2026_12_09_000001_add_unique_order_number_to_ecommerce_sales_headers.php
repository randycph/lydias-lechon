<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddUniqueOrderNumberToEcommerceSalesHeaders extends Migration
{
    public function up()
    {
        $duplicateOrderNumber = DB::table('ecommerce_sales_headers')
            ->select('order_number')
            ->groupBy('order_number')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateOrderNumber) {
            throw new RuntimeException(
                'Cannot enforce unique sales order numbers until existing duplicates are resolved.'
            );
        }

        Schema::table('ecommerce_sales_headers', function (Blueprint $table) {
            $table->unique('order_number', 'ecommerce_sales_headers_order_number_unique');
        });
    }

    public function down()
    {
        Schema::table('ecommerce_sales_headers', function (Blueprint $table) {
            $table->dropUnique('ecommerce_sales_headers_order_number_unique');
        });
    }
}
