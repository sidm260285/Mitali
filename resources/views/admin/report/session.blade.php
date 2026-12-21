@extends('layouts.app')

@section('title', 'Session Report - Mitali SP')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0">Session Report</h4>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.report.session') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="session_id" class="form-label">Session</label>
                    <select name="session_id" id="session_id" class="form-select" @disabled($sessions->isEmpty())>
                        @forelse($sessions as $item)
                            <option value="{{ $item->id }}" @selected($session?->id === $item->id)>{{ $item->name }} ({{ $item->statusLabel() }})</option>
                        @empty
                            <option value="">No session found</option>
                        @endforelse
                    </select>
                </div>
                <div class="col-md-12">
                    <button type="submit" class="btn btn-primary me-2" @disabled($sessions->isEmpty())>Filter</button>
                    <a href="{{ route('admin.report.session') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    @if(! $session || ! $report)
        <div class="card shadow-sm border-0">
            <div class="card-body text-muted">No session found.</div>
        </div>
    @else
        @foreach($report['sections'] as $section)
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white"><h6 class="mb-0">{{ $section['title'] }}</h6></div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>{{ $section['label'] }}</th>
                                <th class="text-end">Total admission</th>
                                <th class="text-end">Total training days</th>
                                <th class="text-end">Min %</th>
                                <th class="text-end">Max %</th>
                                <th class="text-end">Median %</th>
                                <th class="text-end">Avg %</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($section['rows'] as $row)
                                <tr>
                                    <td>{{ $row['name'] }}</td>
                                    <td class="text-end">{{ $row['total_admission'] }}</td>
                                    <td class="text-end">{{ $row['training_days'] }}</td>
                                    <td class="text-end">{{ number_format($row['min'], 2) }}%</td>
                                    <td class="text-end">{{ number_format($row['max'], 2) }}%</td>
                                    <td class="text-end">{{ number_format($row['median'], 2) }}%</td>
                                    <td class="text-end">{{ number_format($row['avg'], 2) }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    @endif
@endsection
