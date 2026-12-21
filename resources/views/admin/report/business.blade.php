@extends('layouts.app')

@section('title', 'Business Report - Mitali SP')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0">Business Report</h4>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.report.business') }}" class="row g-3 align-items-end" id="businessReportFilters">
                <div class="col-md-2">
                    <label for="from_date" class="form-label">From Date</label>
                    <input type="date" name="from_date" id="from_date"
                           class="form-control @error('from_date') is-invalid @enderror"
                           value="{{ old('from_date', $filters['from_date']) }}">
                    @error('from_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label for="to_date" class="form-label">To Date</label>
                    <input type="date" name="to_date" id="to_date"
                           class="form-control @error('to_date') is-invalid @enderror"
                           value="{{ old('to_date', $filters['to_date']) }}">
                    @error('to_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label for="payment_method" class="form-label">Payment Method</label>
                    <select name="payment_method" id="payment_method" class="form-select @error('payment_method') is-invalid @enderror">
                        <option value="all" @selected(old('payment_method', $filters['payment_method']) === 'all')>All</option>
                        <option value="cash" @selected(old('payment_method', $filters['payment_method']) === 'cash')>Cash</option>
                        <option value="bank" @selected(old('payment_method', $filters['payment_method']) === 'bank')>Bank</option>
                    </select>
                    @error('payment_method')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3 {{ old('payment_method', $filters['payment_method']) === 'cash' ? '' : 'd-none' }}" id="cashUserFilter">
                    <label for="user_id" class="form-label">User</label>
                    <select name="user_id" id="user_id" class="form-select">
                        <option value="">All users</option>
                        @foreach($cashUsers as $cashUser)
                            <option value="{{ $cashUser->id }}" @selected((string) old('user_id', $filters['user_id']) === (string) $cashUser->id)>{{ $cashUser->name }}{{ $cashUser->is_active ? '' : ' (Inactive)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 {{ old('payment_method', $filters['payment_method']) === 'bank' ? '' : 'd-none' }}" id="bankFilter">
                    <label for="bank_id" class="form-label">Bank</label>
                    <select name="bank_id" id="bank_id" class="form-select">
                        <option value="">All banks</option>
                        @foreach($banks as $bank)
                            <option value="{{ $bank->id }}" @selected((string) old('bank_id', $filters['bank_id']) === (string) $bank->id)>{{ $bank->name }}{{ $bank->is_active ? '' : ' (Inactive)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-12">
                    <button type="submit" class="btn btn-primary me-2">Filter</button>
                    <a href="{{ route('admin.report.business') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Account Head</th>
                        <th class="text-end">Credit</th>
                        <th class="text-end">Debit</th>
                        <th class="text-end">Net</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="text-end">{{ \App\Support\MoneyHelper::format($row['credit']) }}</td>
                            <td class="text-end">{{ \App\Support\MoneyHelper::format($row['debit']) }}</td>
                            <td class="text-end">{{ \App\Support\MoneyHelper::format($row['net']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="table-light fw-semibold">
                        <td>Total</td>
                        <td class="text-end">{{ \App\Support\MoneyHelper::format($totals['credit']) }}</td>
                        <td class="text-end">{{ \App\Support\MoneyHelper::format($totals['debit']) }}</td>
                        <td class="text-end">{{ \App\Support\MoneyHelper::format($totals['net']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const method = document.getElementById('payment_method');
    const cashUserFilter = document.getElementById('cashUserFilter');
    const bankFilter = document.getElementById('bankFilter');
    const userSelect = document.getElementById('user_id');
    const bankSelect = document.getElementById('bank_id');

    function syncPaymentFilters() {
        const value = method.value;
        const showCash = value === 'cash';
        const showBank = value === 'bank';

        cashUserFilter.classList.toggle('d-none', !showCash);
        bankFilter.classList.toggle('d-none', !showBank);
        userSelect.disabled = !showCash;
        bankSelect.disabled = !showBank;
    }

    method.addEventListener('change', syncPaymentFilters);
    syncPaymentFilters();
});
</script>
@endpush
