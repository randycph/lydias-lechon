<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <title>Driver Sales Summary</title>
    <meta name="description" content="@yield('meta_description', 'Lydia\'s Lechon - The Best Lechon in the Philippines')">
    <meta name="keywords" content="@yield('meta_keywords', 'lechon, filipino food, best lechon, lydia\'s lechon')">
    <meta name="author" content="Lydia's Lechon">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#018441">
    <link rel="canonical" href="{{ rtrim(config('app.canonical_url'), '/') . '/' . ltrim(request()->path(), '/') }}">

    <meta property="og:title" content="@yield('title', 'Lydia\'s Lechon')">
    <meta property="og:description" content="@yield('meta_description', 'Lydia\'s Lechon - The Best Lechon in the Philippines')">
    <meta property="og:image" content="@yield('image', asset('images/lydia-store-img2.png'))">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name', 'Lydia\'s Lechon') }}">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('title', 'Lydia\'s Lechon')">
    <meta name="twitter:description" content="@yield('meta_description', 'Lydia\'s Lechon - The Best Lechon in the Philippines')">
    <meta name="twitter:image" content="@yield('image', asset('images/lydia-store-img2.png'))">
    <meta name="twitter:site" content="@lydiaslechon">
    <meta name="twitter:creator" content="@lydiaslechon">
    <meta name="twitter:url" content="{{ url()->current() }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hurricane&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        @font-face {
            font-family: 'Feelings';
            src: url('{{ asset('fonts/Feelings.ttf') }}') format('opentype');
            font-weight: 500;
            font-style: normal;
        }

        [x-cloak] {
            display: none
        }

        .sheet-body {
            max-height: 80vh;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }
    </style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans:ital,wght@0,100..900;1,100..900&display=swap"
        rel="stylesheet">

    @yield('alpine.plugins')

    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>

</head>

<body class="min-h-screen bg-[#F5F6FA] flex justify-center md:items-center p-4">

    <div x-data="deliveries()" class="w-full max-w-sm relative">
        <!-- LIST -->
        <div x-show="page==='list'">
            <header class="mb-4">
                <h2>Hey {{ auth()->check() ? auth()->user()->name : '' }}</h2>
                <p class="mb-2">Good {{ now()->format('H') < 12 ? 'morning' : (now()->format('H') < 18 ? 'afternoon' : 'evening') }}!</p>
                
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h1 class="text-2xl font-semibold text-gray-900">Deliveries</h1>
                        <p class="text-sm text-gray-500">Assigned to you</p>
                    </div>

                    <a href="admin/driver-sales-transaction/?view=desktop">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25m18 0A2.25 2.25 0 0 0 18.75 3H5.25A2.25 2.25 0 0 0 3 5.25m18 0V12a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 12V5.25" />
                        </svg>
                    </a>
                </div>

                <label class="mt-3 relative block">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">
                        <!-- search icon -->
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6"
                                d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15z" />
                        </svg>
                    </span>
                    <input x-model="q" placeholder="Search name / order #"
                        class="w-full pl-10 pr-4 py-3 rounded-2xl bg-white text-[15px] shadow-sm outline-none ring-1 ring-gray-200 focus:ring-[#FFC83D]/60">
                </label>
            </header>

            <template x-if="loading">
                <div class="text-sm text-gray-500">Loading deliveries…</div>
            </template>

            <div class="space-y-3" x-show="!loading">
                <template x-for="d in filtered" :key="`${d.type}-${d.id}`">
                    <button @click="open(d)"
                        class="w-full text-left rounded-2xl border border-gray-100 bg-white shadow-sm p-3">
                        <div class="flex items-start gap-3">
                            <!-- badge -->
                            <div class="flex">
                                <span 
                                    class="mt-0.5 inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                                    :class="badgeClass(d.delivery_status)"
                                    x-text="(d.delivery_status == 'Returned/Rejected' ? 'Returned' : (d.delivery_status == 'Delivered/Picked Up' ? 'Delivered' : 'In Transit'))">
                                </span>
                            </div>

                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <div class="font-semibold text-gray-900" x-text="d.customer_name"></div>
                                    <div class="text-[13px] text-gray-500" x-text="formatDate(d.date_needed)"></div>
                                </div>
                                <div class="mt-1 text-[13px] text-gray-600">
                                    <span class="font-medium" x-text="'#' + d.order_number"></span>
                                    · <span x-text="d.delivery_type"></span>
                                </div>
                                <div class="mt-1 text-[13px] text-gray-900 font-medium" x-text="money(d.gross_amount)">
                                </div>
                            </div>

                            <span
                                class="shrink-0 h-8 w-8 rounded-full bg-[#FFC83D] flex items-center justify-center shadow">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-gray-900"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7"
                                        d="M9 6l6 6-6 6" />
                                </svg>
                            </span>
                        </div>
                    </button>
                </template>
            </div>
        </div>

        <!-- DETAILS -->
        <div x-show="page==='detail'" x-transition.opacity.duration.150ms class="fixed inset-0 bg-white z-10">
            <div class="max-w-sm mx-auto h-full">

                <!-- Scroll container + collapsing hero -->
                <div class="relative h-full overflow-hidden" x-data="collapsingHero()">
                    <div class="absolute inset-0 overflow-y-auto" x-ref="scroller" @scroll="onScroll">

                        <!-- HERO (height shrinks on scroll) -->
                        <div class="relative w-full" :style="`height:${heroHeight}px`">
                            <img :src="getImage()"
                                class="absolute inset-0 w-full h-full object-cover"
                                :style="`transform:scale(${heroScale})`" alt="" />
                            <!-- gradient for text legibility -->
                            <div class="absolute inset-x-0 top-0 h-28 bg-gradient-to-b from-black/35 to-transparent">
                            </div>

                            <!-- top bar -->
                            <div class="absolute inset-x-0 top-0 p-4 flex items-center justify-start text-white">
                                <button @click="page='list'"
                                    class="h-9 w-9 rounded-full bg-black/30 backdrop-blur flex items-center justify-center">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7"
                                            d="M15 18l-6-6 6-6" />
                                    </svg>
                                </button>
                                <div class="font-medium ml-2">Deliveries</div>
                                <div class="h-9 w-9"></div>
                            </div>
                        </div>

                        <!-- CONTENT -->
                        <div class="-mt-5 rounded-t-3xl bg-white px-5 pb-6 pt-6 space-y-4">
                            <div>
                                <div class="text-sm text-gray-500" x-text="'Order #' + active.order_number"></div>
                                <h2 class="text-xl font-semibold" x-text="active.customer_name"></h2>
                                <div class="mt-1 text-[13px] text-gray-600">
                                    <span x-text="active.delivery_type"></span> ·
                                    <span x-text="formatDate(active.date_needed)"></span>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="badgeClass(active.delivery_status)"
                                    x-text="active.delivery_status || '—'"></span>
                                <span class="text-[15px] font-medium" x-text="money(active.gross_amount)"></span>
                            </div>

                            <template x-if="active.delivery_address">
                                <div class="text-[13px] text-gray-700 flex flex-col gap-4">
                                    <div>
                                        <div class="font-medium mb-1">Delivery address</div>
                                        <div x-text="active.delivery_address"></div>
                                    </div>
                                    <div x-show="active.contact_person">Contact Person: <span
                                            x-text="active.contact_person"></span></div>
                                    <div x-show="active.contact_number">Contact Number: <a
                                            :href="'tel:' + active.contact_number" x-text="active.contact_number"
                                            class="underline"></a></div>

                                    <button type="button" @click="goPrint()" class="mt-2 inline-flex items-center gap-2 text-sm text-gray-600 hover:underline">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" />
                                        </svg> Print Delivery
                                    </button>

                                    <button @click="openDeliveryHistorySheet()" type="button" class="mt-2 inline-flex items-center gap-2 text-sm text-gray-600 hover:underline">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                        </svg>
                                        Delivery History
                                    </button>
                                </div>
                            </template>

                            <div>
                                {{-- make a button that says Update Status middle aligned and awlays stick at the bottom
                                --}}
                                {{-- only show this button if transaction is transit --}}
                                <button class="w-full py-3 bg-[#FFC83D] text-gray-900 font-medium rounded-md shadow"
                                 {{-- x-show="active.delivery_status=='In Transit'" --}}
                                    @click="openSheet()">
                                    Update Status
                                </button>
                            </div>
                        </div>
                        <!-- /CONTENT -->

                        <!-- BACKDROP -->
                        <div x-show="sheetOpen" x-transition.opacity class="fixed inset-0 z-20 bg-black/40"
                            @click="closeSheet()"></div>

                        <!-- BOTTOM SHEET -->
                        <div x-show="sheetOpen" x-trap.noscroll="sheetOpen"
                            x-transition:enter="transition ease-out duration-200"
                            x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
                            class="fixed inset-x-0 bottom-0 z-30" @keydown.escape.prevent.stop="closeSheet()">
                            <div class="mx-auto w-full max-w-sm rounded-t-2xl bg-white shadow-2xl">
                                <!-- Handle -->
                                <div class="flex justify-center pt-3">
                                    <span class="h-1.5 w-12 rounded-full bg-gray-300"></span>
                                </div>

                                <div class="px-5 pb-5 pt-4">
                                    <div class="flex items-center justify-between mb-3">
                                        <h3 class="text-lg font-semibold text-gray-900">Update Status</h3>
                                        <button class="p-2 rounded-full hover:bg-gray-100" @click="closeSheet()">
                                            <svg class="h-5 w-5 text-gray-600" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="1.7" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </div>

                                    <!-- Status -->
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                                    <select x-model="form.status"
                                        class="w-full rounded-xl border-gray-200 text-[15px] focus:ring-[#FFC83D] focus:border-[#FFC83D]">
                                        <template x-for="s in statuses" :key="s">
                                            <option :value="s" x-text="s"></option>
                                        </template>
                                    </select>

                                    <div class="mt-2 text-[13px] text-gray-500" x-show="form.status=='In Transit'" :class="alertColor ? 'text-red-600 font-medium' : ''">
                                        Please select <strong>Delivered/Picked Up</strong> or <strong>Returned/Rejected</strong> to update the delivery status.
                                    </div>

                                    <!-- Remarks -->
                                    <label class="block text-sm font-medium text-gray-700 mt-4 mb-1">Remarks</label>
                                    <textarea x-model="form.remarks" rows="3" placeholder="Add delivery notes…"
                                        class="w-full rounded-xl border-gray-200 text-[15px] focus:ring-[#FFC83D] focus:border-[#FFC83D]"></textarea>

                                    <!-- File upload -->
                                    <div class="mt-4">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Attachment</label>

                                        <input type="file" class="hidden" x-ref="file" @change="onFiles($event)" required>
                                        <div class="flex items-center gap-3">
                                            <button type="button"
                                                class="rounded-xl border border-gray-200 px-3 py-2 text-[14px] shadow-sm hover:bg-gray-50"
                                                @click="$refs.file.click()">
                                                Upload file
                                            </button>
                                            <template x-if="form.fileName">
                                                <div class="text-[13px] text-gray-600 truncate">
                                                    <span class="font-medium" x-text="form.fileName"></span>
                                                    <button class="ml-2 text-gray-500 hover:text-gray-700"
                                                        @click="removeFile()" title="Remove file">×</button>
                                                </div>
                                            </template>
                                        </div>
                                        <p class="mt-1 text-[12px] text-gray-500">JPEG/PNG/PDF up to 10MB.</p>
                                    </div>
                                    <div class="" x-show="attachmentError">
                                        <p class="mt-1 text-sm text-red-600" x-text="attachmentError"></p>
                                    </div>

                                    <!-- Actions -->
                                    <div class="mt-5 flex gap-3">
                                        <button class="flex-1 py-3 rounded-2xl bg-gray-100 text-gray-800"
                                            @click="closeSheet()">Cancel</button>

                                        <button
                                            class="flex-1 py-3 rounded-2xl bg-[#FFC83D] text-gray-900 font-medium disabled:opacity-60"
                                            :disabled="saving" @click="submitStatus()">
                                            <span x-show="!saving">Save</span>
                                            <span x-show="saving" class="inline-flex items-center gap-2">
                                                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24">
                                                    <circle cx="12" cy="12" r="10"
                                                        stroke="currentColor" stroke-width="3" fill="none"
                                                        class="opacity-25" />
                                                    <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="3"
                                                        class="opacity-75" fill="none" />
                                                </svg>
                                                Saving…
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- BACKDROP Delivery History -->
                        <div x-show="deliveryHistorySheet" x-transition.opacity class="fixed inset-0 z-20 bg-black/40"
                            @click="closeDeliveryHistorySheet()"></div>

                        <!-- BOTTOM SHEET -->
                        <div x-show="deliveryHistorySheet" x-trap.noscroll="deliveryHistorySheet"
                            x-transition:enter="transition ease-out duration-200"
                            x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
                            class="fixed inset-x-0 bottom-0 z-30" @keydown.escape.prevent.stop="closeDeliveryHistorySheet()">
                            <div class="mx-auto w-full max-w-sm rounded-t-2xl bg-white shadow-2xl">
                                <!-- Handle -->
                                <div class="flex justify-center pt-3">
                                    <span class="h-1.5 w-12 rounded-full bg-gray-300"></span>
                                </div>

                                <div class="px-5 pb-5 pt-4 sheet-body">
                                    <div class="flex items-center justify-between mb-3">
                                        <h3 class="text-lg font-semibold text-gray-900">Delivery History</h3>
                                        <button class="p-2 rounded-full hover:bg-gray-100" @click="closeDeliveryHistorySheet()">
                                            <svg class="h-5 w-5 text-gray-600" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="1.7" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </div>

                                    <div class="text-left sm:mt-0 sm:ml-4 sm:text-left">

                                        <div class="mt-1 px-2">
                                            <ol class="relative border-s border-gray-200 dark:border-gray-700">
                                                <template x-for="(key, index) in Object.keys(statusMap)" :key="index">
                                                    <li class="mb-10 ms-0 relative pl-8" x-data="{
                                                        isCompleted() {
                                                            return deliveryStatuses.some(s => s.status === key);
                                                        },
                                                        completedAt() {
                                                            const entry = deliveryStatuses.find(s => s.status === key);
                                                            return entry ? formatDate(entry.created_at) : '';
                                                        },
                                                        driverName() {
                                                            const entry = deliveryStatuses.find(s => s.status === 'In Transit');
                                                            return entry ? entry.delivered_by_name : 'No assigned driver';
                                                        },
                                                    }">
                                                        <!-- ICON -->
                                                        <span
                                                            class="absolute flex items-center justify-center w-10 h-10 border rounded-full -start-5 p-1"
                                                            :class="isCompleted() ? 'bg-[#CFEDD6] border-primary' : 'bg-[#ECECEC] border-[#ACACAC]'"
                                                            x-html="getIcon(statusMap[key].icon, isCompleted() ? 'size-6 text-primary' : 'size-6 text-[#ACACAC]')"
                                                        ></span>

                                                        <!-- TITLE -->
                                                        <h3 class="mb-1 font-semibold" :class="isCompleted() ? 'text-primary' : 'text-[#ACACAC]'" x-text="statusMap[key].title"></h3>

                                                        <!-- TIME -->
                                                        <template x-if="isCompleted()">
                                                            <time class="block mb-2 text-xs text-[#717171] float-right mt-1" x-text="completedAt()"></time>
                                                        </template>

                                                        <!-- SUBTITLE -->
                                                        <p class="text-sm" :class="isCompleted() ? 'text-[#717171]' : 'text-[#ACACAC]'" x-text="statusMap[key].subtitle"></p>
                                                        <template x-if="statusMap[key].title == 'In Transit' && isCompleted()">
                                                            <p class="text-sm text-[#ACACAC]">Driver: <span x-text="driverName()"></span></p>
                                                        </template>
                                                    </li>
                                                </template>
                                            </ol>
                                        </div>
                                    </div>
                                    
                                </div>
                            </div>
                        </div>


                        <!-- bottom padding so last content isn't hidden behind iOS bars -->
                        <div class="h-6"></div>
                    </div>
                </div>
                <!-- /scroll container -->
            </div>
        </div>

    </div>

    <script>
        function deliveries() {
            return {
                page: 'list',
                loading: true,
                q: '',
                list: [],
                active: {},
                async init() {
                    try {
                        const r = await fetch(`{{ route('driver.deliveries') }}`);
                        const json = await r.json();
                        this.list = json.data || [];
                    } catch (e) {
                        console.error(e);
                    } finally {
                        this.loading = false;
                    }
                },
                get filtered() {
                    const q = this.q.trim().toLowerCase();
                    if (!q) return this.list;
                    return this.list.filter(d =>
                        (d.customer_name || '').toLowerCase().includes(q) ||
                        (d.order_number || '').toLowerCase().includes(q)
                    );
                },
                open(d) {
                    this.active = d;
                    this.page = 'detail';
                },
                money(n) {
                    return `₱${Number(n||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}`;
                },
                formatDate(d) {
                    if (!d) return '—';
                    return new Date(d).toLocaleDateString();
                },
                formatDateTime(d) {
                    if (!d) return '—';
                    const dt = new Date(d);
                    return dt.toLocaleString();
                },
                formatAddress(a) {
                    if (!a) return '';
                    const parts = ['address1', 'address2', 'city', 'province', 'postal_code', 'region']
                        .map(k => a[k]).filter(Boolean);
                    return parts.join(', ');
                },
                badgeClass(status) {
                    status = (status || '').toLowerCase();
                    if (status.includes('in transit')) return 'bg-yellow-100 text-yellow-800';
                    if (status.includes('delivered') || status.includes('picked')) return 'bg-green-100 text-green-800';
                    if (status.includes('return') || status.includes('reject')) return 'bg-red-100 text-red-800';
                    return 'bg-gray-100 text-gray-700';
                },
                getImage() {
                    return this.active.product ? this.active.product[0].url : null;
                },
                goPrint() {
                    window.location.href = `{{ url('sales-printout-driver') }}/${this.active.HashOrderNumber}`;
                },
                sheetOpen: false,
                saving: false,
                statuses: ['In Transit', 'Delivered/Picked Up', 'Returned/Rejected'],
                form: {
                    status: '',
                    remarks: '',
                    file: null,
                    fileName: ''
                },

                openSheet() {
                    this.form.status = this.active.delivery_status || 'In Transit';
                    this.form.remarks = '';
                    this.form.file = null;
                    this.form.fileName = '';
                    this.sheetOpen = true;
                },

                closeSheet() {
                    this.sheetOpen = false;
                },

                deliveryHistorySheet: false,

                openDeliveryHistorySheet() {
                    const sale = this.active

                    console.log(this.active)

                    this.saleId = sale.order_number;
                    this.saleDate = this.formatDate(sale.created_at);

                    this.deliveryStatuses = sale.deliveryStatuses || [];

                    this.deliveryHistorySheet = true;
                },

                closeDeliveryHistorySheet() {
                    this.deliveryHistorySheet = false;
                },

                onFileChange(e) {
                    const file = e.target.files[0];
                    if (!file) return;
                    if (file.size > 10 * 1024 * 1024) { // 10MB
                        alert('File too large (max 10MB).');
                        e.target.value = '';
                        return;
                    }
                    this.form.file = file;
                    this.form.fileName = file.name;
                },

                removeFile() {
                    this.form.file = null;
                    this.form.fileName = '';
                    this.$refs.file.value = '';
                },

                alertColor: false,

                onFiles(e) {
                    // store as an array (even if only 1 file is chosen)
                    this.form.files = Array.from(e.target.files || []);
                    // still support your old single-file model if you set this.form.file somewhere else
                    if (!this.form.files.length && this.form.file) {
                    this.form.files = [this.form.file];
                    }
                },

                attachmentError: '',

                async submitStatus() {
                    this.saving = true;

                    if (this.form.status == 'In Transit') {
                        this.saving = false;
                        this.alertColor = true;
                        return;
                    }

                    const files = (this.form.files && this.form.files.length)
                        ? this.form.files
                        : (this.form.file ? [this.form.file] : []);

                    if (!files.length) {
                        this.attachmentError = 'Please attach at least one image.';
                        this.saving = false;
                        return;
                    }

                    try {
                        const fd = new FormData();
                        fd.append('type', this.active.type); // 'sales' | 'joborder'
                        fd.append('del_id', this.active.id);
                        fd.append('driver', true);
                        fd.append('delivered_by', this.active.driver_id || '');
                        fd.append('delivery_status', this.form.status);
                        fd.append('del_remarks', this.form.remarks || '');

                        const files = (this.form.files && this.form.files.length)
                            ? this.form.files
                            : (this.form.file ? [this.form.file] : []);

                        for (const f of files) fd.append('image[]', f);


                        const r = await fetch(`{{ route('sales-transaction.delivery_status') }}`, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: fd
                        });

                        if (!r.ok) throw new Error('Failed to save');
                        const json = await r.json();

                        // Optimistically update UI
                        this.active.delivery_status = this.form.status;
                        if (Array.isArray(this.active.statuses)) {
                            this.active.statuses.unshift({
                                id: json.status_id ?? Date.now(),
                                status: this.form.status,
                                note: this.form.remarks,
                                created_at: new Date().toISOString()
                            });
                        }

                        this.sheetOpen = false;
                    } catch (e) {
                        console.error(e);
                        alert('Could not save status. Please try again.');
                    } finally {
                        this.saving = false;
                    }
                },
                
                deliveryStatuses: [],
                saleDate: '',
                sales_header_id: '',
                amount: '',
                saleId: '',

                formatDate(dateString) {
                    const date = new Date(dateString);

                    const month = String(date.getMonth() + 1).padStart(2, '0'); // months are 0-indexed
                    const day = String(date.getDate()).padStart(2, '0');
                    const year = date.getFullYear();

                    let hours = date.getHours();
                    const minutes = String(date.getMinutes()).padStart(2, '0');

                    const ampm = hours >= 12 ? 'PM' : 'AM';
                    hours = hours % 12;
                    hours = hours ? hours : 12; // 0 should be 12
                    const formattedHours = String(hours).padStart(2, '0');

                    return `${month}/${day}/${year} ${formattedHours}:${minutes} ${ampm}`;
                },
                statusMap: {
                    'Open Date': {
                        title: 'Open Date',
                        subtitle: 'Waiting to open order.',
                        icon: 'calendar-days',
                    },
                    'Scheduled for Processing': {
                        title: 'Scheduled for Processing',
                        subtitle: 'Waiting for your payment confirmation.',
                        icon: 'receipt-percent',
                    },
                    'Processing': {
                        title: 'Processing',
                        subtitle: 'We are currently preparing your order.',
                        icon: 'cog-6-tooth',
                    },
                    'In Transit': {
                        title: 'In Transit',
                        subtitle: 'Your order is on the way.',
                        icon: 'truck',
                    },
                    'Delivered/Picked Up': {
                        title: 'Delivered/Picked Up',
                        subtitle: 'Your order has been delivered or picked up.',
                        icon: 'check-circle',
                    },
                    'Returned/Rejected': {
                        title: 'Returned/Rejected',
                        subtitle: 'Your order was returned or rejected.',
                        icon: 'arrow-uturn-left',
                    },
                },
                getIcon(iconName) {
                    switch(iconName) {
                        case 'calendar-days':
                            return `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z" />
                                    </svg>`;
                        case 'receipt-percent':
                            return `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m9 14.25 6-6m4.5-3.493V21.75l-3.75-1.5-3.75 1.5-3.75-1.5-3.75 1.5V4.757c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0 1 11.186 0c1.1.128 1.907 1.077 1.907 2.185ZM9.75 9h.008v.008H9.75V9Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm4.125 4.5h.008v.008h-.008V13.5Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                                    </svg>`;
                        case 'cog-6-tooth' :
                            return `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    </svg>`;
                        case 'archive-box': 
                            return `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                    </svg>`;
                        case 'truck': 
                            return `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" />
                                    </svg>`;
                        case 'check-circle': 
                            return `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                    </svg>`;
                        case 'arrow-uturn-left': 
                            return `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
                                    </svg>`;
                    }
                }

            }
        }
    </script>

    <script>
        function collapsingHero() {
            return {
                // tune these to your taste
                maxH: 280, // initial hero height (px)
                minH: 110, // collapsed height (px)
                st: 0, // scrollTop
                onScroll(e) {
                    this.st = e.target.scrollTop;
                },
                get heroHeight() {
                    // shrink until minH
                    return Math.max(this.minH, this.maxH - this.st);
                },
                get heroScale() {
                    // gentle stretch when pulling down (negative overscroll on iOS)
                    return this.st < 0 ? 1 + Math.min(Math.abs(this.st) / 300, 0.2) : 1;
                }
            }
        }
    </script>


</body>

</html>
