@extends('layouts.app')

@section('title', 'RFID Cards')

@section('content')
@php $prefix = auth()->user()->isAdmin() ? 'admin' : 'executive'; @endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">RFID Cards</h4>
    @if(auth()->user()->isAdmin())
        <a href="{{ route($prefix.'.admission.rfid-cards.create') }}" class="btn btn-form btn-form-primary">
            <i class="bi bi-plus-lg"></i> Add Card
        </a>
    @endif
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route($prefix.'.admission.rfid-cards.index') }}" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="card_number">Card ID</label>
                <input type="text" name="card_number" id="card_number" class="form-control" value="{{ request('card_number') }}">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="session_id">Session</label>
                <select name="session_id" id="session_id" class="form-select">
                    <option value="">All</option>
                    @foreach($sessions as $session)
                        <option value="{{ $session->id }}" @selected((string) request('session_id') === (string) $session->id)>
                            {{ $session->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="status">Status</label>
                <select name="status" id="status" class="form-select">
                    <option value="">All</option>
                    <option value="free" @selected(request('status') === 'free')>Free</option>
                    <option value="in_use" @selected(request('status') === 'in_use')>In use</option>
                    <option value="lost_or_damaged" @selected(request('status') === 'lost_or_damaged')>Lost or damaged</option>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-form btn-form-primary w-100">
                    <i class="bi bi-search"></i> Filter
                </button>
            </div>
        </form>
    </div>
</div>

<div class="table-responsive">
    <table class="table table-hover align-middle">
        <thead>
            <tr>
                <th>Card ID</th>
                <th>Status</th>
                <th>Assigned to</th>
                <th class="text-end">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($cards as $card)
                <tr>
                    <td><code>{{ $card->card_number }}</code></td>
                    <td>{{ $card->statusLabel() }}</td>
                    <td>
                        @if($card->isInUse() && $card->admission)
                            {{ $card->admission->session?->name }} —
                            <a href="{{ route($prefix.'.admission.show', $card->admission) }}">{{ $card->admission->full_name }}</a>
                        @else
                            —
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route($prefix.'.admission.rfid-cards.history', $card) }}" class="btn btn-action btn-action-info" title="History">
                            <i class="bi bi-clock-history"></i>
                        </a>
                        @if($card->isLostOrDamaged())
                            <form method="POST" action="{{ route($prefix.'.admission.rfid-cards.mark-free', $card) }}" class="d-inline"
                                  onsubmit="return confirm('Mark this card free?')">
                                @csrf
                                <button type="submit" class="btn btn-action btn-action-success" title="Mark free">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-muted">No cards found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="d-flex justify-content-center mt-3">
    {{ $cards->links() }}
</div>
@endsection
