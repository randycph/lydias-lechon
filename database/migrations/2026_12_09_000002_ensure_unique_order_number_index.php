<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EnsureUniqueOrderNumberIndex extends Migration
{
    private const INDEX_NAME = 'ecommerce_sales_headers_order_number_repair_unique';

    public function up()
    {
        $indexes = collect(DB::select('SHOW INDEX FROM ecommerce_sales_headers'))
            ->groupBy('Key_name');

        $hasUniqueOrderNumberIndex = $indexes->contains(function ($indexRows) {
            if ($indexRows->count() !== 1) {
                return false;
            }

            $index = $indexRows->first();

            return (int) $index->Non_unique === 0
                && $index->Column_name === 'order_number';
        });

        if ($hasUniqueOrderNumberIndex) {
            return;
        }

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
            $table->unique('order_number', self::INDEX_NAME);
        });
    }

    public function down()
    {
        $repairIndexExists = collect(DB::select('SHOW INDEX FROM ecommerce_sales_headers'))
            ->contains(function ($index) {
                return $index->Key_name === self::INDEX_NAME;
            });

        if (!$repairIndexExists) {
            return;
        }

        Schema::table('ecommerce_sales_headers', function (Blueprint $table) {
            $table->dropUnique(self::INDEX_NAME);
        });
    }
}
