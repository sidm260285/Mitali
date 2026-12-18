@php
    $prefix = auth()->user()->isAdmin() ? 'admin' : 'executive';
    $rfidCardActive = request()->routeIs($prefix.'.admission.rfid-cards.*');
@endphp

<li class="nav-item">
    <a class="nav-link {{ $rfidCardActive ? 'active' : '' }}"
       href="{{ route($prefix.'.admission.rfid-cards.index') }}">RFID Card</a>
</li>
