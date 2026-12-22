@extends('layouts.app')

@section('title', 'Form sell - Mitali SP')

@section('content')
<h4 class="mb-4">Form sell</h4>

@if($sessions->isEmpty())
    <div class="alert alert-warning">No current or upcoming session with a form fee is available.</div>
@else
    @php
        $selectedSession = $sessions->firstWhere('id', (int) old('session_id', $sessions->first()->id)) ?? $sessions->first();
    @endphp
    <form method="POST" action="{{ route((auth()->user()->isAdmin() ? 'admin' : 'executive') . '.admission.form-sell.store') }}">
        @csrf
        @include('partials.form-token')
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white"><h5 class="mb-0">Payment Details</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="session_id" class="form-label">Select Session <span class="text-danger">*</span></label>
                        <select name="session_id" id="session_id" class="form-select @error('session_id') is-invalid @enderror" required>
                            @foreach($sessions as $session)
                                <option value="{{ $session->id }}"
                                        data-form-fee="{{ number_format((float) $session->form_fee, 2, '.', '') }}"
                                        @selected($selectedSession->id == $session->id)>
                                    {{ $session->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('session_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="buyer_name" class="form-label">Buyer Name <span class="text-danger">*</span></label>
                        <input type="text" name="buyer_name" id="buyer_name" class="form-control @error('buyer_name') is-invalid @enderror"
                               value="{{ old('buyer_name') }}" required maxlength="255">
                        @error('buyer_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="amount_display" class="form-label">Form Fee (₹)</label>
                        <input type="text" id="amount_display" class="form-control" readonly
                               value="{{ number_format((float) $selectedSession->form_fee, 2, '.', '') }}">
                    </div>
                    <div class="col-md-4">
                        <label for="payment_mode" class="form-label">Payment Mode <span class="text-danger">*</span></label>
                        <select name="payment_mode" id="payment_mode" class="form-select @error('payment_mode') is-invalid @enderror" required>
                            <option value="cash" @selected(old('payment_mode', 'cash') === 'cash')>Cash</option>
                            <option value="bank" @selected(old('payment_mode') === 'bank')>Bank</option>
                        </select>
                        @error('payment_mode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4" id="bankFields" @if(old('payment_mode') !== 'bank') style="display:none;" @endif>
                        <label for="bank_id" class="form-label">Select Bank <span class="text-danger">*</span></label>
                        <select name="bank_id" id="bank_id" class="form-select @error('bank_id') is-invalid @enderror">
                            <option value="">-- Select Bank --</option>
                            @foreach($banks as $bank)
                                <option value="{{ $bank->id }}" @selected(old('bank_id') == $bank->id)>{{ $bank->name }}</option>
                            @endforeach
                        </select>
                        @error('bank_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4" id="transactionIdField" @if(old('payment_mode') !== 'bank') style="display:none;" @endif>
                        <label for="transaction_id" class="form-label">Ref Transaction ID <span class="text-danger">*</span></label>
                        <input type="text" name="transaction_id" id="transaction_id" class="form-control @error('transaction_id') is-invalid @enderror"
                               value="{{ old('transaction_id') }}" maxlength="100">
                        @error('transaction_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-form btn-form-primary">
                <i class="bi bi-check-lg"></i> Sell Form
            </button>
        </div>
    </form>
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const sessionSelect = document.getElementById('session_id');
    const amountDisplay = document.getElementById('amount_display');
    const paymentMode = document.getElementById('payment_mode');
    const bankFields = document.getElementById('bankFields');
    const transactionIdField = document.getElementById('transactionIdField');

    if (!sessionSelect) {
        return;
    }

    function updateAmount() {
        const option = sessionSelect.selectedOptions[0];
        amountDisplay.value = option ? option.dataset.formFee : '0.00';
    }

    function toggleBankFields() {
        const isBank = paymentMode.value === 'bank';
        bankFields.style.display = isBank ? '' : 'none';
        transactionIdField.style.display = isBank ? '' : 'none';
    }

    sessionSelect.addEventListener('change', updateAmount);
    paymentMode.addEventListener('change', toggleBankFields);
    updateAmount();
    toggleBankFields();
});
</script>
@endpush
