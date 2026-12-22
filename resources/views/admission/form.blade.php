@extends('layouts.app')

@section('title', 'New Admission - ' . ucfirst($sessionType) . ' Session')

@section('content')
<h4 class="mb-4">New Admission ({{ ucfirst($sessionType) }} Session)</h4>

@if($sessions->isEmpty())
    <div class="alert alert-warning">No {{ $sessionType }} session available.</div>
@else
    <form method="POST" action="{{ route((auth()->user()->isAdmin() ? 'admin' : 'executive') . '.admission.store') }}" id="admissionForm">
        @csrf
        @include('partials.form-token')

        {{-- Session Selection --}}
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white"><h5 class="mb-0">Session</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="session_id" class="form-label">Select Session <span class="text-danger">*</span></label>
                        <select name="session_id" id="session_id" class="form-select @error('session_id') is-invalid @enderror" required>
                            @foreach($sessions as $session)
                                <option value="{{ $session->id }}" @selected(old('session_id', $selectedSession?->id) == $session->id)>
                                    {{ $session->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('session_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="session_start_date" class="form-label">Session Start Date</label>
                        <input type="text" id="session_start_date" class="form-control" readonly>
                    </div>
                    <div class="col-md-4">
                        <label for="session_end_date" class="form-label">Session End Date</label>
                        <input type="text" id="session_end_date" class="form-control" readonly>
                    </div>
                </div>
            </div>
        </div>

        {{-- Personal Details --}}
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white"><h5 class="mb-0">Personal Details</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="full_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" id="full_name" class="form-control @error('full_name') is-invalid @enderror"
                               value="{{ old('full_name') }}" required>
                        @error('full_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-2">
                        <label for="physically_disabled" class="form-label">Physically Disabled? <span class="text-danger">*</span></label>
                        <select name="physically_disabled" id="physically_disabled" class="form-select @error('physically_disabled') is-invalid @enderror" required>
                            <option value="">-- Select --</option>
                            <option value="1" @selected(old('physically_disabled') === '1')>Yes</option>
                            <option value="0" @selected(old('physically_disabled') === '0')>No</option>
                        </select>
                        @error('physically_disabled')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label for="gender" class="form-label">Gender <span class="text-danger">*</span></label>
                        <select name="gender" id="gender" class="form-select @error('gender') is-invalid @enderror" required>
                            <option value="">-- Select --</option>
                            @foreach(\App\Models\Admission::genders() as $g)
                                <option value="{{ $g }}" @selected(old('gender') === $g)>{{ ucfirst($g) }}</option>
                            @endforeach
                        </select>
                        @error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label for="date_of_birth" class="form-label">Date of Birth <span class="text-danger">*</span></label>
                        <input type="date" name="date_of_birth" id="date_of_birth" class="form-control @error('date_of_birth') is-invalid @enderror"
                               max="{{ \App\Models\Admission::latestDateOfBirth() }}"
                               value="{{ old('date_of_birth') }}" required>
                        @error('date_of_birth')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Member must be at least 1 year old.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="mobile_no" class="form-label">Mobile No. <span class="text-danger">*</span></label>
                        <input type="text" name="mobile_no" id="mobile_no" class="form-control @error('mobile_no') is-invalid @enderror"
                               value="{{ old('mobile_no') }}" required>
                        @error('mobile_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="guardian_name" class="form-label">Guardian Name <span class="text-danger">*</span></label>
                        <input type="text" name="guardian_name" id="guardian_name" class="form-control @error('guardian_name') is-invalid @enderror"
                               value="{{ old('guardian_name') }}" required>
                        @error('guardian_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="relation" class="form-label">Relation <span class="text-danger">*</span></label>
                        <select name="relation" id="relation" class="form-select @error('relation') is-invalid @enderror" required>
                            <option value="">-- Select --</option>
                            @foreach(\App\Models\Admission::relations() as $r)
                                <option value="{{ $r }}" @selected(old('relation') === $r)>{{ ucfirst($r) }}</option>
                            @endforeach
                        </select>
                        @error('relation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="emergency_contact_no" class="form-label">Emergency Contact No. <span class="text-danger">*</span></label>
                        <input type="text" name="emergency_contact_no" id="emergency_contact_no" class="form-control @error('emergency_contact_no') is-invalid @enderror"
                               value="{{ old('emergency_contact_no') }}" required>
                        @error('emergency_contact_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="police_station" class="form-label">Police Station <span class="text-danger">*</span></label>
                        <input type="text" name="police_station" id="police_station" class="form-control @error('police_station') is-invalid @enderror"
                               value="{{ old('police_station') }}" required>
                        @error('police_station')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="pin_code" class="form-label">Pin Code <span class="text-danger">*</span></label>
                        <input type="text" name="pin_code" id="pin_code" class="form-control @error('pin_code') is-invalid @enderror"
                               value="{{ old('pin_code') }}" required>
                        @error('pin_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="address" class="form-label">Full Address <span class="text-danger">*</span></label>
                        <textarea name="address" id="address" rows="2" class="form-control @error('address') is-invalid @enderror" required>{{ old('address') }}</textarea>
                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- Swimming Details --}}
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white"><h5 class="mb-0">Swimming Details</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="session_membership_id" class="form-label">Membership Card <span class="text-danger">*</span></label>
                        <select name="session_membership_id" id="session_membership_id" class="form-select @error('session_membership_id') is-invalid @enderror" required>
                            <option value="">-- Select Membership --</option>
                        </select>
                        @error('session_membership_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        @php $selectedCard = old('rfid_card_id') ? \App\Models\RfidCard::query()->find(old('rfid_card_id')) : null; @endphp
                        <label for="rfid_card_number" class="form-label">RFID Card <span class="text-danger">*</span></label>
                        <input type="text" id="rfid_card_number" class="form-control @error('rfid_card_id') is-invalid @enderror"
                               value="{{ $selectedCard?->card_number }}" placeholder="Click to tap a card" readonly>
                        <input type="hidden" name="rfid_card_id" id="rfid_card_id" value="{{ old('rfid_card_id') }}">
                        @error('rfid_card_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label for="is_extended_membership" class="form-label">Extended Session <span class="text-danger">*</span></label>
                        <select name="is_extended_membership" id="is_extended_membership" class="form-select @error('is_extended_membership') is-invalid @enderror" required>
                            <option value="0" @selected(old('is_extended_membership', '0') === '0')>No</option>
                            <option value="1" @selected(old('is_extended_membership') === '1')>Yes</option>
                        </select>
                        @error('is_extended_membership')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label">Select Batch(es) <span class="text-danger">*</span></label>
                        <div id="batchSelection" class="row g-2">
                            <p class="text-muted small">Select a session and membership first.</p>
                        </div>
                        <div id="batchHint" class="text-muted small mt-1"></div>
                        @error('batch_ids')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- Payment Details --}}
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white"><h5 class="mb-0">Payment Details</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="amount_display" class="form-label">Total Amount (₹)</label>
                        <input type="text" id="amount_display" class="form-control" readonly value="0.00">
                        <div class="form-check mt-2">
                            <input type="checkbox" name="including_form" id="including_form" value="1"
                                   class="form-check-input @error('including_form') is-invalid @enderror"
                                   @checked(old('including_form'))>
                            <label class="form-check-label" for="including_form">Including form</label>
                            @error('including_form')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div id="feeBreakdown" class="small text-muted mt-2" hidden>
                            <div>Membership (<span id="bdMembershipName"></span>): ₹<span id="bdMembershipAmount"></span></div>
                            <div>Age Fee (<span id="bdAgeLabel"></span>): ₹<span id="bdAgeFee"></span></div>
                            <div>Form Fee: ₹<span id="bdFormFee"></span></div>
                            <div id="bdExtendedRow">Extended Fee: ₹<span id="bdExtendedFee"></span></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label for="payment_mode" class="form-label">Payment Mode <span class="text-danger">*</span></label>
                        <select name="payment_mode" id="payment_mode" class="form-select @error('payment_mode') is-invalid @enderror" required>
                            <option value="cash" @selected(old('payment_mode', 'cash') === 'cash')>Cash</option>
                            <option value="bank" @selected(old('payment_mode') === 'bank')>Bank</option>
                        </select>
                        @error('payment_mode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4" id="bankFields" style="display:none;">
                        <label for="bank_id" class="form-label">Select Bank <span class="text-danger">*</span></label>
                        <select name="bank_id" id="bank_id" class="form-select @error('bank_id') is-invalid @enderror">
                            <option value="">-- Select Bank --</option>
                            @foreach($banks as $bank)
                                <option value="{{ $bank->id }}" @selected(old('bank_id') == $bank->id)>{{ $bank->name }}</option>
                            @endforeach
                        </select>
                        @error('bank_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4" id="transactionIdField" style="display:none;">
                        <label for="transaction_id" class="form-label">Ref Transaction ID <span class="text-danger">*</span></label>
                        <input type="text" name="transaction_id" id="transaction_id" class="form-control @error('transaction_id') is-invalid @enderror"
                               value="{{ old('transaction_id') }}">
                        @error('transaction_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="rfidTapModal" tabindex="-1" aria-labelledby="rfidTapTitle" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="rfidTapTitle">Tap a card</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">Tap a free card on the reader.</p>
                        <input type="text" id="rfid_capture" class="form-control" autocomplete="off" placeholder="Waiting for a card">
                        <div id="rfid_capture_error" class="text-danger small mt-2"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-form btn-form-primary">
                <i class="bi bi-check-lg"></i> Submit Admission
            </button>
        </div>
    </form>
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const sessionSelect = document.getElementById('session_id');
    const membershipSelect = document.getElementById('session_membership_id');
    const batchContainer = document.getElementById('batchSelection');
    const batchHint = document.getElementById('batchHint');
    const dobInput = document.getElementById('date_of_birth');
    const amountDisplay = document.getElementById('amount_display');
    const extendedSelect = document.getElementById('is_extended_membership');
    const includingForm = document.getElementById('including_form');
    const startDateInput = document.getElementById('session_start_date');
    const endDateInput = document.getElementById('session_end_date');
    const feeBreakdown = document.getElementById('feeBreakdown');
    const paymentMode = document.getElementById('payment_mode');
    const bankFields = document.getElementById('bankFields');
    const transactionIdField = document.getElementById('transactionIdField');
    const form = document.getElementById('admissionForm');

    const sessionDataUrlBase = "{{ route((auth()->user()->isAdmin() ? 'admin' : 'executive') . '.admission.session-data', ['session' => '__ID__']) }}";
    const feeUrl = "{{ route((auth()->user()->isAdmin() ? 'admin' : 'executive') . '.admission.calculate-fee') }}";

    let sessionData = null;
    let feeRequest = 0;

    function loadSessionData() {
        const sessionId = sessionSelect.value;
        if (!sessionId) return;

        const url = sessionDataUrlBase.replace('__ID__', sessionId);
        fetch(url)
            .then(r => r.json())
            .then(data => {
                sessionData = data;
                populateMemberships(data.memberships);
                populateBatches(data.batches);
                recalculateAmount();
            });
    }

    function populateMemberships(memberships) {
        membershipSelect.innerHTML = '<option value="">-- Select Membership --</option>';
        memberships.forEach(m => {
            const slotLabel = m.no_of_slot === -1 ? 'Any Slot' : m.no_of_slot + ' Slot(s)';
            const opt = document.createElement('option');
            opt.value = m.id;
            opt.textContent = `${m.card_name} (${slotLabel}, \u20B9${m.membership_cost.toFixed(2)})`;
            opt.dataset.slots = m.no_of_slot;
            if ("{{ old('session_membership_id') }}" == m.id) opt.selected = true;
            membershipSelect.appendChild(opt);
        });
    }

    function populateBatches(batches) {
        batchContainer.innerHTML = '';
        batches.forEach(b => {
            const col = document.createElement('div');
            col.className = 'col-md-4';
            const availText = b.available !== null ? ` (${b.available} seats)` : '';
            col.innerHTML = `
                <div class="form-check">
                    <input class="form-check-input batch-check" type="checkbox" name="batch_ids[]"
                           value="${b.id}" id="batch_${b.id}">
                    <label class="form-check-label" for="batch_${b.id}">
                        ${b.label}${availText}
                    </label>
                </div>
            `;
            batchContainer.appendChild(col);
        });
        updateBatchConstraints();
    }

    function getRequiredSlots() {
        const selected = membershipSelect.selectedOptions[0];
        if (!selected || !selected.dataset.slots) return null;
        return parseInt(selected.dataset.slots);
    }

    function updateBatchConstraints() {
        const slots = getRequiredSlots();
        const checkboxes = batchContainer.querySelectorAll('.batch-check');

        if (slots === null) {
            batchHint.textContent = '';
            return;
        }

        if (slots === -1) {
            checkboxes.forEach(cb => {
                cb.checked = true;
                cb.disabled = true;
            });
            batchHint.textContent = 'All batches are automatically selected for this membership.';
        } else {
            checkboxes.forEach(cb => cb.disabled = false);
            const checkedCount = batchContainer.querySelectorAll('.batch-check:checked').length;

            if (checkedCount >= slots) {
                checkboxes.forEach(cb => {
                    if (!cb.checked) cb.disabled = true;
                });
            }
            batchHint.textContent = `Select exactly ${slots} batch(es).`;
        }
    }

    function resetBatches() {
        const checkboxes = batchContainer.querySelectorAll('.batch-check');
        checkboxes.forEach(cb => {
            cb.checked = false;
            cb.disabled = false;
        });
    }

    function updateSessionDates() {
        if (!sessionData) {
            startDateInput.value = '';
            endDateInput.value = '';
            return;
        }

        startDateInput.value = sessionData.from_date || '';
        const extended = extendedSelect.value === '1';
        endDateInput.value = extended ? (sessionData.extended_date || '') : (sessionData.to_date || '');
    }

    function hideBreakdown() {
        feeBreakdown.hidden = true;
    }

    function money(value) {
        return Number(value).toFixed(2);
    }

    function showBreakdown(data) {
        document.getElementById('bdMembershipName').textContent = data.membership_name;
        document.getElementById('bdMembershipAmount').textContent = money(data.membership_amount);
        document.getElementById('bdAgeLabel').textContent = data.age_label;
        document.getElementById('bdAgeFee').textContent = money(data.age_fee);
        document.getElementById('bdFormFee').textContent = money(data.form_fee);
        document.getElementById('bdExtendedRow').hidden = !data.is_extended;
        document.getElementById('bdExtendedFee').textContent = money(data.extended_fee);
        feeBreakdown.hidden = false;
        amountDisplay.value = money(data.amount);
    }

    function recalculateAmount() {
        updateSessionDates();

        if (!sessionData || !membershipSelect.value || !dobInput.value) {
            amountDisplay.value = '0.00';
            hideBreakdown();
            return;
        }

        const requestId = ++feeRequest;
        const params = new URLSearchParams({
            session_id: sessionSelect.value,
            session_membership_id: membershipSelect.value,
            date_of_birth: dobInput.value,
            is_extended_membership: extendedSelect.value,
            including_form: includingForm.checked ? '1' : '0',
        });

        fetch(feeUrl + '?' + params.toString())
            .then(r => r.json())
            .then(data => {
                if (requestId !== feeRequest) return;

                if (!data.membership_name) {
                    amountDisplay.value = data.error || '0.00';
                    hideBreakdown();
                    return;
                }

                showBreakdown(data);
            });
    }

    function validateBatchSelection() {
        const slots = getRequiredSlots();
        if (slots === null) {
            alert('Please select a membership card.');
            return false;
        }

        if (slots === -1) return true;

        const checkedCount = batchContainer.querySelectorAll('.batch-check:checked').length;

        if (checkedCount !== slots) {
            alert(`Please select exactly ${slots} batch(es). You have selected ${checkedCount}.`);
            return false;
        }

        return true;
    }

    sessionSelect.addEventListener('change', loadSessionData);

    membershipSelect.addEventListener('change', () => {
        resetBatches();
        updateBatchConstraints();
        recalculateAmount();
    });

    dobInput.addEventListener('change', recalculateAmount);
    extendedSelect.addEventListener('change', recalculateAmount);
    includingForm.addEventListener('change', recalculateAmount);

    batchContainer.addEventListener('change', function (e) {
        if (e.target.classList.contains('batch-check')) {
            updateBatchConstraints();
        }
    });

    paymentMode.addEventListener('change', function () {
        const isBank = this.value === 'bank';
        bankFields.style.display = isBank ? '' : 'none';
        transactionIdField.style.display = isBank ? '' : 'none';
    });

    form.addEventListener('submit', function (e) {
        if (!validateBatchSelection()) {
            e.preventDefault();
        }
    });

    if (paymentMode.value === 'bank') {
        bankFields.style.display = '';
        transactionIdField.style.display = '';
    }

    loadSessionData();

    const rfidField = document.getElementById('rfid_card_number');
    const rfidId = document.getElementById('rfid_card_id');
    const rfidCapture = document.getElementById('rfid_capture');
    const rfidError = document.getElementById('rfid_capture_error');
    const rfidModalEl = document.getElementById('rfidTapModal');
    const lookupUrl = @json(route((auth()->user()->isAdmin() ? 'admin' : 'executive').'.admission.rfid-lookup'));

    if (rfidField && rfidModalEl && window.bootstrap) {
        const rfidModal = new bootstrap.Modal(rfidModalEl);

        rfidField.addEventListener('click', function () {
            rfidError.textContent = '';
            rfidCapture.value = '';
            rfidModal.show();
        });

        rfidModalEl.addEventListener('shown.bs.modal', function () {
            rfidCapture.focus();
        });

        rfidCapture.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            const number = rfidCapture.value.trim();
            rfidCapture.value = '';

            if (number === '') {
                rfidError.textContent = 'Tap a card.';
                return;
            }

            fetch(lookupUrl + '?card_number=' + encodeURIComponent(number), {
                headers: { 'Accept': 'application/json' },
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (data.error) {
                        rfidError.textContent = data.error;
                        rfidCapture.focus();
                        return;
                    }

                    rfidId.value = data.id;
                    rfidField.value = data.card_number;
                    rfidError.textContent = '';
                    rfidModal.hide();
                })
                .catch(function () {
                    rfidError.textContent = 'Could not check this card. Try again.';
                    rfidCapture.focus();
                });
        });
    }
});
</script>
@endpush
