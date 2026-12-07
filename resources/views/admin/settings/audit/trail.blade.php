@extends('admin.layouts.report')

@section('pagetitle')
    Audit Trail
@endsection

@section('content')
    <div class="container-fluid">
        <h4>Audit Trail</h4>
        <form method="get" action="{{ route('settings.audit') }}" class="row mb-3">
            <div class="col-md-2">
                <label for="user_id">User ID</label>
                <input id="user_id" name="user_id" class="form-control" value="{{ request('user_id') }}">
            </div>
            <div class="col-md-3">
                <label for="reference">Reference</label>
                <input id="reference" name="reference" class="form-control" value="{{ request('reference') }}">
            </div>
            <div class="col-md-2">
                <label for="start">From</label>
                <input id="start" type="date" name="start" class="form-control" value="{{ request('start') }}">
            </div>
            <div class="col-md-2">
                <label for="end">To</label>
                <input id="end" type="date" name="end" class="form-control" value="{{ request('end') }}">
            </div>
            <div class="col-md-2 align-self-end">
                <button class="btn btn-primary" type="submit">Search</button>
                <a class="btn btn-light" href="{{ route('settings.audit') }}">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Actor</th>
                        <th>Activity</th>
                        <th>Reference</th>
                        <th>Before</th>
                        <th>After</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($events as $event)
                        <tr>
                            <td>{{ $event->occurred_at }}</td>
                            <td>
                                {{ $event->actor_name }}
                                @if (!$event->actor_id && $event->session_owner_id)
                                    <small>(later signed in as {{ $event->sessionOwner->name ?? "user #" . $event->session_owner_id }})</small>
                                @endif
                            </td>
                            <td>
                                {{ $event->description }}
                                @if ($event->response_status)
                                    <small>(HTTP {{ $event->response_status }})</small>
                                @endif
                            </td>
                            <td>{{ $event->reference }}</td>
                            <td><pre style="white-space: pre-wrap; word-break: break-word;">{{ $event->old_values }}</pre></td>
                            <td><pre style="white-space: pre-wrap; word-break: break-word;">{{ $event->new_values }}</pre></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No audit events found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $events->links() }}
    </div>
@endsection
