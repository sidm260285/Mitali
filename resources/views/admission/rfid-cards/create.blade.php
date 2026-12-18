@extends('layouts.app')

@section('title', 'Add RFID Card')

@section('content')
<h4 class="mb-4">Add RFID Card</h4>

<div class="card shadow-sm border-0">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.admission.rfid-cards.store') }}" id="addCardForm">
            @csrf
            <div class="col-md-6">
                <label for="card_capture" class="form-label">Card ID <span class="text-danger">*</span></label>
                <input type="text" id="card_capture" class="form-control @error('card_number') is-invalid @enderror"
                       placeholder="Tap a card" autocomplete="off" autofocus
                       value="{{ old('card_number') }}">
                <input type="hidden" name="card_number" id="card_number" value="{{ old('card_number') }}">
                <div class="form-text">Tap the card on the reader. The number cannot be typed.</div>
                @error('card_number')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="form-actions mt-4">
                <button type="submit" class="btn btn-form btn-form-primary" id="saveCard" @disabled(! old('card_number'))>
                    <i class="bi bi-check-lg"></i> Save Card
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const capture = document.getElementById('card_capture');
    const hidden = document.getElementById('card_number');
    const save = document.getElementById('saveCard');
    const form = document.getElementById('addCardForm');

    capture.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();
        const value = capture.value.trim();
        hidden.value = value;
        save.disabled = value === '';
    });

    form.addEventListener('submit', function (event) {
        if (! hidden.value.trim()) {
            event.preventDefault();
            capture.focus();
        }
    });
});
</script>
@endpush
