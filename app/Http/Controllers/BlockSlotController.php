<?php

namespace App\Http\Controllers;

use App\Services\AuditTrail;

use App\EcommerceModel\Branch;
use App\Models\BlockedSlot;
use App\Models\Deliverablecities;
use App\Models\Product;
use App\Models\ProductCategory;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BlockSlotController extends Controller
{
    public function events()
    {
        $blocks = BlockedSlot::with([
                'products:id,name',
                'categories:id,name',
                'comboProducts:id,name',
                'comboCategories:id,name',
                'locations:id,name',
                'cities:id,province,city'
            ])
            ->orderBy('date')
            ->get();

        // Group by full block signature (including pivot sets)
        $groups = $blocks->groupBy(function ($b) {

            $productIds = $b->products->pluck('id')->sort()->implode(',');
            $categoryIds = $b->categories->pluck('id')->sort()->implode(',');
            $locationIds = $b->locations->pluck('id')->sort()->implode(',');
            $cityIds = $b->cities->pluck('id')->sort()->implode(',');
            $comboProductIds = $b->comboProducts->pluck('id')->sort()->implode(',');
            $comboCategoryIds = $b->comboCategories->pluck('id')->sort()->implode(',');

            return implode('|', [
                $b->scope,
                $b->block_type,
                $b->is_all_day,
                $b->start_time,
                $b->end_time,
                $productIds,
                $categoryIds,
                $locationIds,
                $cityIds,
                $comboProductIds,
                $comboCategoryIds
            ]);
        });

        $events = [];

        // Process each group independently
        foreach ($groups as $group) {

            $group = $group->sortBy('date')->values();

            $current = null;

            foreach ($group as $block) {

                if (
                    $current &&
                    \Carbon\Carbon::parse($current['end'])
                        ->addDay()
                        ->toDateString() === $block->date
                ) {
                    // Extend date range
                    $current['end'] = $block->date;
                } else {

                    if ($current) {
                        $events[] = $this->formatEvent($current);
                    }

                    $current = [
                        'id' => $block->id,
                        'group_id' => $block->group_id,
                        'scope' => $block->scope,
                        'block_type' => $block->block_type,
                        'start' => $block->date,
                        'end' => $block->date,
                        'start_time' => $block->start_time,
                        'end_time' => $block->end_time,
                        'is_all_day' => $block->is_all_day,
                        'products' => $block->products,
                        'categories' => $block->categories,
                        'combo_products' => $block->comboProducts,
                        'combo_categories' => $block->comboCategories,
                        'locations' => $block->locations,
                        'cities' => $block->cities
                    ];
                }
            }

            if ($current) {
                $events[] = $this->formatEvent($current);
            }
        }

        return $events;
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'scope' => 'required|in:all,category,product,location',
            'block_type' => 'required|in:both,delivery,pickup',

            'category_ids' => 'nullable|array',
            'category_ids.*' => 'integer|exists:product_categories,id',

            'product_ids' => 'nullable|array',
            'product_ids.*' => 'integer|exists:products,id',

            'location_ids' => 'nullable|array',
            'location_ids.*' => 'integer|exists:branches,id',

            'city_ids' => 'nullable|array',
            'city_ids.*' => 'integer|exists:deliverable_cities,id',

            'combo_product_ids' => 'nullable|array',
            'combo_product_ids.*' => 'integer|exists:products,id',

            'dates' => 'required|array|min:1',
            'dates.*' => 'date',

            'is_all_day' => 'required|boolean',

            'times' => 'nullable|array',
            'times.*.start' => 'required_if:is_all_day,false|date_format:H:i',
            'times.*.end' => 'required_if:is_all_day,false|date_format:H:i',

            'combo_product_ids' => 'nullable|array',
            'combo_product_ids.*' => 'integer|exists:products,id',

            'combo_category_ids' => 'nullable|array',
            'combo_category_ids.*' => 'integer|exists:product_categories,id',

            'date_mode' => 'required|in:range,multiple',
        ]);

        DB::transaction(function () use ($validated) {

            $groupId = (string) Str::uuid();

            $scope = $validated['scope'];

            // FILTER BASED ON SCOPE
            $productIds  = $validated['product_ids'] ?? [];
            $categoryIds = $validated['category_ids'] ?? [];
            $locationIds = $validated['location_ids'] ?? [];
            $cityIds = $validated['city_ids'] ?? [];
            $comboProductIds = $validated['combo_product_ids'] ?? [];
            $comboCategoryIds = $validated['combo_category_ids'] ?? [];

            if ($scope === 'category') {
                $productIds = [];
            }

            if ($scope === 'product') {
                $categoryIds = [];
            }

            if ($scope === 'all') {
                $productIds = [];
                $categoryIds = [];
            }
            
            $newData = [
                'block' => [
                    'scope' => $validated['scope'],
                    'block_type' => $validated['block_type'],
                    'date_mode' => $validated['date_mode'],
                    'is_all_day' => $validated['is_all_day'] ? 'All Day' : 'Time Slot',
                    'dates' => $validated['dates'],
                    'times' => $validated['is_all_day'] ? [] : ($validated['times'] ?? []),
                ],
                'products' => Product::whereIn('id', $productIds)->pluck('name')->toArray(),
                'categories' => ProductCategory::whereIn('id', $categoryIds)->pluck('name')->toArray(),
                'locations' => Branch::whereIn('id', $locationIds)->pluck('name')->toArray(),
                'cities' => Deliverablecities::whereIn('id', $cityIds)->pluck('city')->toArray(),
                'combo_products' => Product::whereIn('id', $comboProductIds)->pluck('name')->toArray(),
                'combo_categories' => ProductCategory::whereIn('id', $comboCategoryIds)->pluck('name')->toArray(),
            ];

            foreach ($validated['dates'] as $date) {

                if ($validated['is_all_day']) {

                    $blockedSlot = BlockedSlot::create([
                        'scope'       => $validated['scope'],
                        'block_type'  => $validated['block_type'],
                        'date'        => $date,
                        'start_time'  => null,
                        'end_time'    => null,
                        'is_all_day'  => true,
                        'group_id'    => $groupId,
                        'date_mode'   => $validated['date_mode']
                    ]);

                    // Attach products
                    if (!empty($productIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->products(), 'sync', $productIds);
                    }

                    // Attach categories
                    if (!empty($categoryIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->categories(), 'sync', $categoryIds);
                    }
                    
                    // Attach combo products
                    if (!empty($comboProductIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->comboProducts(), 'sync', $comboProductIds);
                    }

                    if (!empty($comboCategoryIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->comboCategories(), 'sync', $comboCategoryIds);
                    }

                    // Attach locations
                    if (!empty($locationIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->locations(), 'sync', $locationIds);
                    }

                    if (!empty($cityIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->cities(), 'sync', $cityIds);
                    }

                    continue;
                }

                foreach ($validated['times'] as $time) {

                    $blockedSlot = BlockedSlot::create([
                        'scope'       => $validated['scope'],
                        'block_type'  => $validated['block_type'],
                        'date'        => $date,
                        'start_time'  => $time['start'],
                        'end_time'    => $time['end'],
                        'is_all_day'  => false,
                        'group_id'    => $groupId,
                        'date_mode'   => $validated['date_mode']
                    ]);

                    if (!empty($productIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->products(), 'sync', $productIds);
                    }

                    if (!empty($categoryIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->categories(), 'sync', $categoryIds);
                    }

                    if (!empty($locationIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->locations(), 'sync', $locationIds);
                    }

                    if (!empty($cityIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->cities(), 'sync', $cityIds);
                    }

                    if (!empty($comboProductIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->comboProducts(), 'sync', $comboProductIds);
                    }

                    if (!empty($comboCategoryIds)) {
                        app(AuditTrail::class)->changeRelation($blockedSlot->comboCategories(), 'sync', $comboCategoryIds);
                    }
                }
            }

            $this->recordBlockAction(
                'block_slot_group_created',
                'created block slot group #' . $groupId,
                $groupId,
                null,
                $newData
            );
        });


        return response()->json([
            'message' => 'Blocked dates saved successfully'
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'scope' => 'required|in:all,category,product,location',
            'block_type' => 'required|in:both,delivery,pickup',
            'is_all_day' => 'required|boolean',

            'product_ids' => 'nullable|array',
            'category_ids' => 'nullable|array',
            'location_ids' => 'nullable|array',
            'city_ids' => 'nullable|array',
            'combo_product_ids' => 'nullable|array',
            'combo_category_ids' => 'nullable|array',

            'start_time' => 'nullable',
            'end_time' => 'nullable',
        ]);

        $block = BlockedSlot::findOrFail($id);
        $block->load([
            'products:id,name',
            'categories:id,name',
            'locations:id,name',
            'cities:id,province,city',
            'comboProducts:id,name',
            'comboCategories:id,name',
        ]);
        $oldValues = $this->blockSnapshot($block);

        $scope = $validated['scope'];

        // FILTER BASED ON SCOPE
        $productIds  = $validated['product_ids'] ?? [];
        $categoryIds = $validated['category_ids'] ?? [];
        $locationIds = $validated['location_ids'] ?? [];
        $cityIds = $validated['city_ids'] ?? [];
        $comboProductIds = $validated['combo_product_ids'] ?? [];
        $comboCategoryIds = $validated['combo_category_ids'] ?? [];

        if ($scope === 'category') {
            $productIds = [];
        }

        if ($scope === 'product') {
            $categoryIds = [];
        }

        if ($scope === 'all') {
            $productIds = [];
            $categoryIds = [];
        }

        // UPDATE BLOCK
        $block->update([
            'scope' => $scope,
            'block_type' => $validated['block_type'],
            'is_all_day' => $validated['is_all_day'],
            'start_time' => $validated['is_all_day'] ? null : ($validated['start_time'] ?? null),
            'end_time' => $validated['is_all_day'] ? null : ($validated['end_time'] ?? null),
        ]);

        // SYNC RELATIONS
        app(AuditTrail::class)->changeRelation($block->products(), 'sync', $productIds);
        app(AuditTrail::class)->changeRelation($block->categories(), 'sync', $categoryIds);
        app(AuditTrail::class)->changeRelation($block->locations(), 'sync', $locationIds);
        app(AuditTrail::class)->changeRelation($block->cities(), 'sync', $cityIds);
        app(AuditTrail::class)->changeRelation($block->comboProducts(), 'sync', $validated['combo_product_ids'] ?? []);
        app(AuditTrail::class)->changeRelation($block->comboCategories(), 'sync', $validated['combo_category_ids'] ?? []);

        $block->refresh()->load([
            'products:id,name',
            'categories:id,name',
            'locations:id,name',
            'cities:id,province,city',
            'comboProducts:id,name',
            'comboCategories:id,name',
        ]);

        $this->recordBlockAction(
            'block_slot_updated',
            'updated block slot #' . $block->id,
            $block->group_id,
            $oldValues,
            $this->blockSnapshot($block)
        );

        return response()->json([
            'message' => 'Block updated successfully',
            'data' => $block->load([
                'products:id,name',
                'categories:id,name',
                'locations:id,name',
                'cities:id,province,city',
                'comboProducts:id,name'
            ])
        ]);
    }

    public function destroy(Request $request, $groupId)
    {
        DB::transaction(function () use ($request, $groupId) {

            $query = BlockedSlot::where('group_id', $groupId);

            // If specific date clicked
            if ($request->filled('date')) {
                $query->whereDate('date', $request->date);
            }

            // If specific time clicked (NOT all-day)
            if ($request->filled('start_time') && $request->filled('end_time')) {
                $query->where('start_time', $request->start_time)
                    ->where('end_time', $request->end_time);
            }

            $blocks = $query->with([
                'products:id,name',
                'categories:id,name',
                'locations:id,name',
                'cities:id,province,city',
                'comboProducts:id,name',
                'comboCategories:id,name'
            ])->get();

            $oldData = $blocks->map(fn ($block) => $this->blockSnapshot($block))->values()->all();

            foreach ($blocks as $block) {
                app(AuditTrail::class)->changeRelation($block->products(), 'detach');
                app(AuditTrail::class)->changeRelation($block->categories(), 'detach');
                app(AuditTrail::class)->changeRelation($block->locations(), 'detach');
                app(AuditTrail::class)->changeRelation($block->cities(), 'detach');
                app(AuditTrail::class)->changeRelation($block->comboProducts(), 'detach');
                app(AuditTrail::class)->changeRelation($block->comboCategories(), 'detach');
                $block->delete();
            }

            $type = 'delete';

            if ($request->filled('date') && !$request->filled('start_time')) {
                $type = 'delete_date';
            }

            if ($request->filled('date') && $request->filled('start_time')) {
                $type = 'delete_timeslot';
            }

            if (!$request->filled('date')) {
                $type = 'delete_entire_group';
            }

            $description = match($type) {
                'delete' => 'Deleted block slot',
                'delete_date' => 'Deleted block (date)',
                'delete_timeslot' => 'Deleted block (time slot)',
                'delete_entire_group' => 'Deleted entire block group',
                default => 'Deleted block'
            };

            $this->recordBlockAction(
                'block_slot_group_deleted',
                strtolower($description) . ' #' . $groupId,
                $groupId,
                $oldData,
                null
            );
        });

        return response()->json([
            'message' => 'Block deleted successfully'
        ]);
    }

    public function destroyMonth(Request $request)
    {
        $request->validate([
            'month' => 'required|date_format:Y-m',
        ]);

        $monthStart = Carbon::createFromFormat('Y-m', $request['month'])->startOfMonth()->toDateString();
        $monthEnd = Carbon::createFromFormat('Y-m', $request['month'])->endOfMonth()->toDateString();
        $year = Carbon::createFromFormat('Y-m', $request['month'])->year;
        $month = Carbon::createFromFormat('Y-m', $request['month'])->month;

        DB::transaction(function () use ($monthStart, $monthEnd, $year, $month) {

            $blocks = BlockedSlot::whereBetween('date', [$monthStart, $monthEnd])->get();

            $before = $blocks->map(fn ($block) => $this->blockSnapshot($block))->values()->all();
            
            foreach ($blocks as $block) {
                app(AuditTrail::class)->changeRelation($block->products(), 'detach');
                app(AuditTrail::class)->changeRelation($block->categories(), 'detach');
                app(AuditTrail::class)->changeRelation($block->locations(), 'detach');
                app(AuditTrail::class)->changeRelation($block->cities(), 'detach');
                app(AuditTrail::class)->changeRelation($block->comboProducts(), 'detach');
                app(AuditTrail::class)->changeRelation($block->comboCategories(), 'detach');
                $block->delete();
            }

            if ($before) {
                $this->recordBlockAction(
                    'block_slots_month_deleted',
                    'deleted all block slots for ' . sprintf('%04d-%02d', $year, $month),
                    sprintf('%04d-%02d', $year, $month),
                    $before,
                    null
                );
            }
        });

        return response()->json([
            'message' => 'Blocks for the month deleted successfully'
        ]);
    }

    private function formatEvent($b)
    {
        return [
            'id' => $b['id'],
            'title' => strtoupper($b['scope']) . ' BLOCKED',

            'start' => $b['is_all_day']
                ? $b['start']
                : $b['start'] . 'T' . $b['start_time'],

            'end' => $b['is_all_day']
                ? \Carbon\Carbon::parse($b['end'])->addDay()->toDateString()
                : $b['end'] . 'T' . $b['end_time'],

            'allDay' => $b['is_all_day'],

            'extendedProps' => [
                'group_id' => $b['group_id'],

                'date_start' => $b['start'],
                'date_end'   => $b['end'],

                'is_range' => $b['start'] !== $b['end'],

                'scope' => $b['scope'],
                'block_type' => $b['block_type'],
                'start_time' => $b['start_time'],
                'end_time' => $b['end_time'],
                'is_all_day' => $b['is_all_day'],
                'products' => $b['products'],
                'categories' => $b['categories'],
                'locations' => $b['locations'],
                'cities' => $b['cities'],
                'combo_products' => $b['combo_products'],
                'combo_categories' => $b['combo_categories']
            ],
        ];
    }

    public function getCheckoutBlocks(Request $request)
    {
        $validated = $request->validate([
            'product_ids' => 'required|array|min:1',
            'product_ids.*' => 'integer|exists:products,id',

            'location' => 'nullable|string',

            'city' => 'nullable|string',
            'province' => 'nullable|string'
        ]);

        $city = $validated['city'] ?? null;
        $province = $validated['province'] ?? null;

        if ($city && $province) {
            $validated['city_ids'] = Deliverablecities::where('city', $city)
                ->where('province', $province)
                ->pluck('id')
                ->toArray();
        }

        $productIds = $validated['product_ids'];
        $location = $validated['location'] ?? null;
        $cityIds = $validated['city_ids'] ?? [];

        // Get category IDs from cart products
        $categoryIds = Product::whereIn('id', $productIds)
            ->pluck('category_id')
            ->unique()
            ->values()
            ->toArray();

        $today = Carbon::today()->toDateString();

        $branch = Branch::where('name', $location)->first();
        $locationIds = $branch ? [$branch->id] : [];

        $blocks = BlockedSlot::with([
                'products:id',
                'categories:id',
                'comboProducts:id',
                'comboCategories:id',
                'locations:id,name',
                'cities:id,province,city'
            ])
            ->whereDate('date', '>=', $today)
            ->where(function ($query) use ($productIds, $categoryIds, $locationIds, $cityIds) {

                // ALL scope
                $query->where('scope', 'all')

                // PRODUCT scope
                ->orWhere(function ($q) use ($productIds) {
                    $q->where('scope', 'product')
                    ->whereHas('products', function ($sub) use ($productIds) {
                        $sub->whereIn('products.id', $productIds);
                    });
                })

                // CATEGORY scope
                ->orWhere(function ($q) use ($categoryIds) {
                    $q->where('scope', 'category')
                    ->whereHas('categories', function ($sub) use ($categoryIds) {
                        $sub->whereIn('product_categories.id', $categoryIds);
                    });
                })

                // LOCATION scope
                ->orWhere(function ($q) use ($locationIds) {
                    $q->where('scope', 'location')
                    ->whereHas('locations', function ($sub) use ($locationIds) {
                        $sub->whereIn('branches.id', $locationIds);
                    });
                })

                // CITY scope
                ->orWhere(function ($q) use ($cityIds) {
                    $q->where('scope', 'location')
                    ->whereHas('cities', function ($sub) use ($cityIds) {
                        $sub->whereIn('deliverable_cities.id', $cityIds);
                    });
                });

            })
            ->orderBy('date')
            ->get([
                'id',
                'date',
                'scope',
                'block_type',
                'is_all_day',
                'start_time',
                'end_time',
            ])
            ->filter(function ($block) use ($productIds, $categoryIds, $locationIds, $cityIds) {

                $matchProduct = $block->products->isEmpty()
                    || $block->products->pluck('id')->intersect($productIds)->isNotEmpty();

                $matchCategory = $block->categories->isEmpty()
                    || $block->categories->pluck('id')->intersect($categoryIds)->isNotEmpty();

                $matchLocation = $block->locations->isEmpty()
                    || $block->locations->pluck('id')->intersect($locationIds)->isNotEmpty();

                $matchCity = $block->cities->isEmpty()
                    || $block->cities->pluck('id')->intersect($cityIds)->isNotEmpty();

                $hasCombo = $block->comboProducts->isNotEmpty();

                $comboProductMatch = $block->comboProducts->isNotEmpty()
                    && $block->comboProducts->pluck('id')->intersect($productIds)->isNotEmpty();

                $comboCategoryMatch = $block->comboCategories->isNotEmpty()
                    && $block->comboCategories->pluck('id')->intersect($categoryIds)->isNotEmpty();

                if ($comboProductMatch || $comboCategoryMatch) {
                    return false;
                }
                
                // if ($hasCombo) {

                //     $comboMatch = $block->comboProducts
                //         ->pluck('id')
                //         ->intersect($productIds)
                //         ->isNotEmpty();

                //     if ($comboMatch) {
                //         return false;
                //     }
                // }
                
                $matchGeo = $matchLocation || $matchCity;

                return $matchProduct && $matchCategory && $matchGeo;
            })
            ->values();;

        return response()->json($blocks);
    }

    public function updateSingle(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'group_id' => 'required',
            'start_time' => 'nullable',
            'end_time' => 'nullable',

            'combo_product_ids' => 'nullable|array',
            'combo_product_ids.*' => 'integer|exists:products,id',
        ]);

        DB::transaction(function () use ($validated) {

            $query = BlockedSlot::where('group_id', $validated['group_id'])
                ->whereDate('date', $validated['date']);

            if (!empty($validated['start_time'])) {
                $query->where('start_time', $validated['start_time'])
                    ->where('end_time', $validated['end_time']);
            }

            $blocks = $query->get();

            foreach ($blocks as $block) {
                $block->load('comboProducts:id,name');
                $oldValues = $this->blockSnapshot($block);

                // combo products
                app(AuditTrail::class)->changeRelation($block->comboProducts(), 'sync', $validated['combo_product_ids'] ?? []);

                $block->load('comboProducts:id,name');
                $this->recordBlockAction(
                    'block_slot_updated',
                    'updated block slot #' . $block->id,
                    $block->group_id,
                    $oldValues,
                    $this->blockSnapshot($block)
                );
            }
        });

        return response()->json(['message' => 'Block updated']);
    }

    public function updateGroup(Request $request, $groupId)
    {
        DB::transaction(function () use ($groupId, $request) {

            $validated = $request->validate([
                'scope' => 'required|in:all,category,product,location',
                'block_type' => 'required|in:both,delivery,pickup',

                'category_ids' => 'nullable|array',
                'product_ids' => 'nullable|array',
                'location_ids' => 'nullable|array',
                'city_ids' => 'nullable|array',
                'combo_product_ids' => 'nullable|array',
                'combo_category_ids' => 'nullable|array',

                'dates' => 'required|array',
                'dates.*' => 'date',

                'is_all_day' => 'required|boolean',

                'times' => 'nullable|array',
                'times.*.start' => 'required_if:is_all_day,false',
                'times.*.end' => 'required_if:is_all_day,false',

                'date_mode' => 'required|in:range,multiple',
            ]);

            // DELETE EXISTING GROUP
            $blocks = BlockedSlot::with([
                'products:id,name',
                'categories:id,name',
                'locations:id,name',
                'cities:id,province,city',
                'comboProducts:id,name',
                'comboCategories:id,name'
            ])->where('group_id', $groupId)->get();

            $oldData = $blocks->map(fn ($block) => $this->blockSnapshot($block))->values()->all();
            
            foreach ($blocks as $block) {
                app(AuditTrail::class)->changeRelation($block->products(), 'detach');
                app(AuditTrail::class)->changeRelation($block->categories(), 'detach');
                app(AuditTrail::class)->changeRelation($block->locations(), 'detach');
                app(AuditTrail::class)->changeRelation($block->cities(), 'detach');
                app(AuditTrail::class)->changeRelation($block->comboProducts(), 'detach');
                app(AuditTrail::class)->changeRelation($block->comboCategories(), 'detach');
                $block->delete();
            }

            // APPLY SCOPE FILTERING
            $scope = $validated['scope'];

            $productIds  = $validated['product_ids'] ?? [];
            $categoryIds = $validated['category_ids'] ?? [];
            $locationIds = $validated['location_ids'] ?? [];
            $cityIds = $validated['city_ids'] ?? [];
            $comboIds    = $validated['combo_product_ids'] ?? [];
            $comboCategoryIds = $validated['combo_category_ids'] ?? [];

            if ($scope === 'category') {
                $productIds = [];
            }

            if ($scope === 'product') {
                $categoryIds = [];
            }

            if ($scope === 'all') {
                $productIds = [];
                $categoryIds = [];
            }

            $newData = [
                'block' => [
                    'scope' => $validated['scope'],
                    'block_type' => $validated['block_type'],
                    'date_mode' => $validated['date_mode'],
                    'is_all_day' => $validated['is_all_day'] ? 'All Day' : 'Time Slot',
                    'dates' => $validated['dates'],
                    'times' => $validated['is_all_day'] ? [] : ($validated['times'] ?? []),
                ],
                'products' => Product::whereIn('id', $productIds)->pluck('name')->toArray(),
                'categories' => ProductCategory::whereIn('id', $categoryIds)->pluck('name')->toArray(),
                'locations' => Branch::whereIn('id', $locationIds)->pluck('name')->toArray(),
                'cities' => Deliverablecities::whereIn('id', $cityIds)->pluck('city')->toArray(),
                'combo_products' => Product::whereIn('id', $comboIds)->pluck('name')->toArray(),
                'combo_categories' => ProductCategory::whereIn('id', $comboCategoryIds)->pluck('name')->toArray(),
            ];

            // RECREATE BLOCKS
            foreach ($validated['dates'] as $date) {

                // ALL DAY
                if ($validated['is_all_day']) {

                    $block = BlockedSlot::create([
                        'scope'       => $scope,
                        'block_type'  => $validated['block_type'],
                        'date'        => $date,
                        'start_time'  => null,
                        'end_time'    => null,
                        'is_all_day'  => true,
                        'group_id'    => $groupId,
                        'date_mode'   => $validated['date_mode'],
                    ]);

                    $this->syncRelations($block, $productIds, $categoryIds, $locationIds, $cityIds, $comboIds, $comboCategoryIds);
                    continue;
                }

                // TIME SLOTS
                foreach ($validated['times'] ?? [] as $time) {

                    $block = BlockedSlot::create([
                        'scope'       => $scope,
                        'block_type'  => $validated['block_type'],
                        'date'        => $date,
                        'start_time'  => $time['start'],
                        'end_time'    => $time['end'],
                        'is_all_day'  => false,
                        'group_id'    => $groupId,
                        'date_mode'   => $validated['date_mode'],
                    ]);

                    $this->syncRelations($block, $productIds, $categoryIds, $locationIds, $cityIds, $comboIds, $comboCategoryIds);
                }
            }

            $this->recordBlockAction(
                'block_slot_group_updated',
                'updated block slot group #' . $groupId,
                $groupId,
                $oldData,
                $newData
            );
        });

        return response()->json(['message' => 'Block updated']);
    }

    private function syncRelations($block, $productIds, $categoryIds, $locationIds, $cityIds, $comboIds, $comboCategoryIds)
    {
        app(AuditTrail::class)->changeRelation($block->products(), 'sync', $productIds);
        app(AuditTrail::class)->changeRelation($block->categories(), 'sync', $categoryIds);
        app(AuditTrail::class)->changeRelation($block->locations(), 'sync', $locationIds);
        app(AuditTrail::class)->changeRelation($block->cities(), 'sync', $cityIds);
        app(AuditTrail::class)->changeRelation($block->comboProducts(), 'sync', $comboIds);
        app(AuditTrail::class)->changeRelation($block->comboCategories(), 'sync', $comboCategoryIds);
    }

    private function blockSnapshot(BlockedSlot $block): array
    {
        $block->loadMissing([
            'products:id,name',
            'categories:id,name',
            'locations:id,name',
            'cities:id,province,city',
            'comboProducts:id,name',
            'comboCategories:id,name',
        ]);

        return [
            'id' => $block->id,
            'date' => $block->date,
            'start_time' => $block->start_time,
            'end_time' => $block->end_time,
            'is_all_day' => (bool) $block->is_all_day,
            'scope' => $block->scope,
            'block_type' => $block->block_type,
            'date_mode' => $block->date_mode,
            'products' => $block->products->pluck('name')->all(),
            'categories' => $block->categories->pluck('name')->all(),
            'locations' => $block->locations->pluck('name')->all(),
            'cities' => $block->cities->map(fn ($city) => $city->city . ' (' . $city->province . ')')->all(),
            'combo_products' => $block->comboProducts->pluck('name')->all(),
            'combo_categories' => $block->comboCategories->pluck('name')->all(),
        ];
    }

    private function recordBlockAction(
        string $type,
        string $description,
        string $reference,
        $oldValues,
        $newValues
    ): void {
        app(AuditTrail::class)->record($type, $description, [
            'subject_type' => BlockedSlot::class,
            'subject_id' => $reference,
            'reference' => $reference,
            'old_values' => $oldValues === null
                ? null
                : json_encode($oldValues, JSON_INVALID_UTF8_SUBSTITUTE),
            'new_values' => $newValues === null
                ? null
                : json_encode($newValues, JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
    }

    private function attachRelations($blockedSlot, $validated)
    {
        if (!empty($validated['product_ids'])) {
            app(AuditTrail::class)->changeRelation($blockedSlot->products(), 'attach', $validated['product_ids']);
        }

        if (!empty($validated['category_ids'])) {
            app(AuditTrail::class)->changeRelation($blockedSlot->categories(), 'attach', $validated['category_ids']);
        }

        if (!empty($validated['location_ids'])) {
            app(AuditTrail::class)->changeRelation($blockedSlot->locations(), 'attach', $validated['location_ids']);
        }

        if (!empty($validated['city_ids'])) {
            app(AuditTrail::class)->changeRelation($blockedSlot->cities(), 'attach', $validated['city_ids']);
        }

        if (!empty($validated['combo_product_ids'])) {
            app(AuditTrail::class)->changeRelation($blockedSlot->comboProducts(), 'attach', $validated['combo_product_ids']);
        }
    }

    public function show($id)
    {
        $block = BlockedSlot::with([
            'products:id,name',
            'categories:id,name',
            'locations:id,name',
            'cities:id,city,province',
            'comboProducts:id,name'
        ])->findOrFail($id);

        return response()->json($block);
    }

    public function showGroup($groupId)
    {
        $blocks = BlockedSlot::with([
            'products:id,name',
            'categories:id,name',
            'locations:id,name',
            'cities:id,city,province',
            'comboProducts:id,name',
            'comboCategories:id,name'
        ])
        ->where('group_id', $groupId)
        ->orderBy('date')
        ->get();

        if ($blocks->isEmpty()) {
            return response()->json(['message' => 'Not found'], 404);
        }

        $dates = $blocks->pluck('date')->unique()->values();

        $timeSlots = $blocks
            ->pluck('start_time')
            ->filter()
            ->unique()
            ->values();

        $first = $blocks->first();

        return response()->json([
            'group_id' => $groupId,
            'scope' => $first->scope,
            'block_type' => $first->block_type,
            'is_all_day' => $first->is_all_day,

            'products' => $first->products,
            'categories' => $first->categories,
            'locations' => $first->locations,
            'cities' => $first->cities,
            'combo_products' => $first->comboProducts,
            'combo_categories' => $first->comboCategories,

            'dates' => $dates,
            'time_slots' => $timeSlots,
            'date_mode' => $first->date_mode
        ]);
    }

    public function recordLog($validated, $date, $productIds, $categoryIds, $locationIds, $cityIds, $comboProductIds, $comboCategoryIds, $groupId, $blockedSlot, $type = 'create', $oldBlocks = [])
    {
        $blocks = [
            'scope' => $validated['scope'],
            'block_type' => $validated['block_type'],
            'date' => $date,
            'is_all_day' =>  $blockedSlot->is_all_day ? 'All Day' : 'Time Slot',
            'date_mode' => $validated['date_mode'],
            'times' => $blockedSlot->is_all_day == false ? [
                'start_time' => $blockedSlot?->start_time,
                'end_time' => $blockedSlot?->end_time
            ] : null
        ];

        $product = Product::select('id', 'name')->whereIn('id', $productIds)->get()->toArray();

        $productNames = [];
        foreach ($product as $key => $value) {
            $productNames[] = $value['name'];
        }

        $category = ProductCategory::select('id', 'name')->whereIn('id', $categoryIds)->get()->toArray();

        $categoryNames = [];
        foreach ($category as $key => $value) {
            $categoryNames[] = $value['name'];
        }

        $location = Branch::select('id', 'name')->whereIn('id', $locationIds)->get()->toArray();

        $locationNames = [];
        foreach ($location as $key => $value) {
            $locationNames[] = $value['name'];
        }

        $city = Deliverablecities::select('id', 'city', 'province')->whereIn('id', $cityIds)->get()->toArray();

        $cityNames = [];
        foreach ($city as $key => $value) {
            $cityNames[] = $value['city'] . ' (' . $value['province'] . ')';
        }

        $comboProduct = Product::select('id', 'name')->whereIn('id', $comboProductIds)->get()->toArray();

        $comboProductNames = [];
        foreach ($comboProduct as $key => $value) {
            $comboProductNames[] = $value['name'];
        }

        $comboCategory = ProductCategory::select('id', 'name')->whereIn('id', $comboCategoryIds)->get()->toArray();

        $comboCategoryNames = [];
        foreach ($comboCategory as $key => $value) {
            $comboCategoryNames[] = $value['name'];
        }

        $description = match($type) {
            'create' => 'Created block slot',
            'update' => 'Updated block slot',
            'delete' => 'Deleted block slot',
            'delete_date' => 'Deleted block (date)',
            'delete_timeslot' => 'Deleted block (time slot)',
            'delete_entire_group' => 'Deleted entire block group',
            'delete_month' => 'Deleted blocks for month',
            default => 'Activity'
        };

        $this->recordBlockAction(
            'block_slot_' . $type,
            $description,
            (string) $groupId,
            $oldBlocks,
            [
                'block' => $blocks,
                'products' => $product ? $productNames : null,
                'categories' => $category ? $categoryNames : null,
                'locations' => $location ? $locationNames : null,
                'cities' => $city ? $cityNames : null,
                'combo_products' => $comboProductNames ? $comboProductNames : null,
                'combo_categories' => $comboCategory ? $comboCategoryNames : null
            ]
        );
    }
    
}
