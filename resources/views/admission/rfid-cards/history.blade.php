@extends('layouts.app')

@section('title', 'Card History')

@section('content')
@php $prefix = auth()->user()->isAdmin() ? 'admin' : 'executive'; @endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Card history — {{ $card->card_number }}</h4>
    <a href="{{ route($prefix.'.admission.rfid-cards.index') }}" class="btn btn-outline-secondary">Back</a>
</div>

<p class="text-muted">Current status: {{ $card->statusLabel() }}</p>

<div class="table-responsive">
    <table class="table table-hover align-middle">
        <thead>
            <tr>
                <th>When</th>
                <th>Action</th>
                <th>Member</th>
                <th>Session</th>
                <th>By</th>
            </tr>
        </thead>
        <tbody>
            @forelse($card->histories as $row)
                <tr>
                    <td>{{ $row->created_at?->format('d M Y, h:i A') }}</td>
                    <td>{{ $row->actionLabel() }}</td>
                    <td>
                        @if($row->admission_id && $row->admission)
                            <a href="{{ route($prefix.'.admission.show', $row->admission) }}">{{ $row->person_name }}</a>
                        @else
                            {{ $row->person_name ?: '—' }}
                        @endif
                    </td>
                    <td>{{ $row->session_name ?: '—' }}</td>
                    <td>{{ $row->user?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-muted">No history yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
