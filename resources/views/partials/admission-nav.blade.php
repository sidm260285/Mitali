@php
    $isAdmin = auth()->user()->isAdmin();
    $prefix = $isAdmin ? 'admin' : 'executive';
    $rfidCardActive = request()->routeIs($prefix.'.admission.rfid-cards.*');
    $admissionActive = request()->routeIs($prefix.'.admission.*') && ! $rfidCardActive;
@endphp

<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ $admissionActive ? 'active' : '' }}" href="#" role="button"
       data-bs-toggle="dropdown" aria-expanded="false">
        Admission
    </a>
    <ul class="dropdown-menu shadow">
        <li>
            <a class="dropdown-item {{ request()->routeIs($prefix.'.admission.form-sell') ? 'active' : '' }}"
               href="{{ route($prefix.'.admission.form-sell') }}">Form sell</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs($prefix.'.admission.current') ? 'active' : '' }}"
               href="{{ route($prefix.'.admission.current') }}">Current Session</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs($prefix.'.admission.upcoming') ? 'active' : '' }}"
               href="{{ route($prefix.'.admission.upcoming') }}">Upcoming Session</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs($prefix.'.admission.list') ? 'active' : '' }}"
               href="{{ route($prefix.'.admission.list') }}">List of Admission</a>
        </li>
    </ul>
</li>
