@extends('admin.layouts.report')

@section('pagetitle')
    Audit Activity Report
@endsection

@section('content')
    <div class="container-fluid">
        <div class="text-center mg-b-20">
            <img height="100px" src="{{ asset('images/lydias1965.png') }}" alt="Lydia's Lechon">
            <h4 class="mg-b-0 tx-spacing--1">Audit Activity Report</h4>
        </div>

        <form method="get" action="{{ route('settings.audit') }}" class="mg-b-30">
            <div class="row row-sm align-items-end">
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="search">Sales Order, Job Order, or Customer</label>
                        <input id="search" name="search" class="form-control input-sm" value="{{ request('search') }}" placeholder="Enter a number or name">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="start">Start Date (Log Date)</label>
                        <input id="start" type="date" name="start" class="form-control input-sm" value="{{ request('start') }}">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="end">End Date (Log Date)</label>
                        <input id="end" type="date" name="end" class="form-control input-sm" value="{{ request('end') }}">
                    </div>
                </div>
                <div class="col-md-3 filter-action mg-r-5">
                    <button type="button" id="toggle-advanced-filters" class="btn btn-success mg-t-7 mg-r-5 btn-sm">Advanced Filter</button>
                    <button type="submit" class="btn btn-primary mg-t-7 mg-r-5 btn-sm">Generate</button>
                    <a href="{{ route('settings.audit') }}" class="btn btn-info mg-t-7 mg-r-5 btn-sm">Reset</a>
                </div>
            </div>

            <div id="audit-advanced-filters" class="row row-sm" @if (!request()->filled('reference') && !request()->filled('user_id')) style="display: none;" @endif>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="reference">Reference contains</label>
                        <input id="reference" name="reference" class="form-control input-sm" value="{{ request('reference') }}">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="user_id">User name</label>
                        <select id="user_id" name="user_id" class="form-control" style="width: 100%;">
                            <option></option>
                            @if ($selectedUser)
                                <option value="{{ $selectedUser->id }}" selected>
                                    {{ $selectedUser->name }}{{ $selectedUser->email ? ' (' . $selectedUser->email . ')' : '' }}
                                </option>
                            @endif
                        </select>
                    </div>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table id="example" border="1" class="display nowrap" style="width:100%; font: normal 13px/150% Arial, sans-serif, Helvetica;">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Actor</th>
                        <th>Action</th>
                        <th>Order / Reference</th>
                        <th>Page</th>
                        <th>Before</th>
                        <th>After</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($events as $event)
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($event->occurred_at)->format('M d, Y h:i:s A') }}</td>
                            <td>
                                {{ $event->actor_name }}
                                @if (!$event->actor_id && $event->session_owner_id)
                                    <small>(later signed in as {{ $event->sessionOwner->name ?? "user #" . $event->session_owner_id }})</small>
                                @endif
                            </td>
                            <td>
                                <strong>{{ $event->display_action }}</strong>
                                <span class="d-block">{{ $event->display_summary }}</span>
                                @if ($event->display_result)
                                    <small class="d-block text-muted">Result: {{ $event->display_result }}</small>
                                @endif
                            </td>
                            <td>{{ $event->reference }}</td>
                            <td>{{ $event->display_page }}</td>
                            <td>
                                @if ($event->display_old_values)
                                    <details>
                                        <summary>Show {{ count($event->display_old_values) }} value(s)</summary>
                                        <ul class="mb-0 pl-3">
                                            @foreach ($event->display_old_values as $label => $value)
                                                <li><strong>{{ $label }}:</strong> {{ $value }}</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @else
                                    <span class="text-muted">No previous values</span>
                                @endif
                            </td>
                            <td>
                                @if ($event->display_new_values)
                                    <details>
                                        <summary>Show {{ count($event->display_new_values) }} value(s)</summary>
                                        <ul class="mb-0 pl-3">
                                            @foreach ($event->display_new_values as $label => $value)
                                                <li><strong>{{ $label }}:</strong> {{ $value }}</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @else
                                    <span class="text-muted">No new values</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No audit events found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $events->links() }}
    </div>
@endsection

@section('pagecss')
    <link rel="stylesheet" href="{{ asset('css/dashforge.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dashforge.dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dashforge.demo.css') }}">
    <link rel="stylesheet" href="{{ asset('css/skin.deepblue.css') }}">
    <link rel="stylesheet" href="{{ asset('css/custom-admin.css') }}">
    <link href="{{ asset('lib/select2/css/select2.min.css') }}" rel="stylesheet" />
    <style>
        .select2-container {
            width: 100% !important;
        }

        #example th,
        #example td {
            vertical-align: top;
            word-break: break-word;
        }

        #example th {
            position: relative;
            white-space: nowrap;
            word-break: normal;
            padding-right: 30px !important;
        }

        #example thead th.sorting::before,
        #example thead th.sorting::after,
        #example thead th.sorting_asc::before,
        #example thead th.sorting_asc::after,
        #example thead th.sorting_desc::before,
        #example thead th.sorting_desc::after,
        #example thead th.sorting_asc_disabled::before,
        #example thead th.sorting_asc_disabled::after,
        #example thead th.sorting_desc_disabled::before,
        #example thead th.sorting_desc_disabled::after {
            content: "" !important;
            position: absolute;
            right: 9px;
            left: auto;
            display: block;
            width: 0;
            height: 0;
            border-left: 4px solid transparent;
            border-right: 4px solid transparent;
            opacity: 0.35;
        }

        #example thead th.sorting::before,
        #example thead th.sorting_asc::before,
        #example thead th.sorting_desc::before,
        #example thead th.sorting_asc_disabled::before,
        #example thead th.sorting_desc_disabled::before {
            top: calc(50% - 7px);
            bottom: auto;
            border-top: 0;
            border-bottom: 5px solid #52606d;
        }

        #example thead th.sorting::after,
        #example thead th.sorting_asc::after,
        #example thead th.sorting_desc::after,
        #example thead th.sorting_asc_disabled::after,
        #example thead th.sorting_desc_disabled::after {
            top: calc(50% + 2px);
            bottom: auto;
            border-top: 5px solid #52606d;
            border-bottom: 0;
        }

        #example thead th.sorting_asc::before,
        #example thead th.sorting_desc::after {
            opacity: 1;
        }

        #example thead th.sorting_asc::after,
        #example thead th.sorting_desc::before,
        #example thead th.sorting_asc_disabled::before,
        #example thead th.sorting_desc_disabled::after {
            opacity: 0;
        }

        #example th:nth-child(3),
        #example td:nth-child(3) {
            min-width: 250px;
        }

        #example th:nth-child(6),
        #example td:nth-child(6),
        #example th:nth-child(7),
        #example td:nth-child(7) {
            min-width: 220px;
        }

        @page {
            size: auto;
        }
    </style>
@endsection

@section('pagejs')
    <script src="{{ asset('lib/select2/js/select2.min.js') }}"></script>
@endsection

@section('customjs')
    <script src="{{ asset('js/datatables/Buttons-1.6.1/js/buttons.colVis.min.js') }}"></script>
    <script>
        $(function () {
            $('#toggle-advanced-filters').on('click', function () {
                $('#audit-advanced-filters').toggle();
            });

            $('#user_id').select2({
                placeholder: 'Search by name',
                allowClear: true,
                minimumInputLength: 2,
                ajax: {
                    url: '{{ route('audit.search-actors') }}',
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return { q: params.term };
                    },
                    processResults: function (data) {
                        return { results: data.results };
                    },
                    cache: true,
                },
            });

            $('#example').DataTable({
                dom: 'Bfrtip',
                pageLength: 20,
                paging: false,
                info: false,
                order: [],
                buttons: [
                    {
                        extend: 'print',
                        exportOptions: { columns: ':visible' },
                    },
                    {
                        extend: 'copy',
                        exportOptions: { columns: ':visible' },
                    },
                    {
                        extend: 'csv',
                        filename: 'AuditActivityReport',
                        title: 'Audit Activity Report',
                        exportOptions: { columns: ':visible' },
                    },
                    {
                        extend: 'excel',
                        filename: 'AuditActivityReport',
                        title: 'Audit Activity Report',
                        exportOptions: { columns: ':visible' },
                    },
                    {
                        extend: 'pdf',
                        filename: 'AuditActivityReport',
                        title: 'Audit Activity Report',
                        orientation: 'landscape',
                        pageSize: 'LEGAL',
                        exportOptions: { columns: ':visible' },
                    },
                    {
                        extend: 'colvis',
                        text: 'Column visibility',
                    },
                ],
            });
        });
    </script>
@endsection
