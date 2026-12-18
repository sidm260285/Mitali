@php
    $masterActive = request()->routeIs(
        'admin.executives.*',
        'admin.banks.*',
        'admin.sessions.*',
        'admin.admission.rfid-cards.*',
        'admin.trainers.*',
        'admin.account-heads.*',
    );
@endphp

<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ $masterActive ? 'active' : '' }}" href="#" role="button"
       data-bs-toggle="dropdown" aria-expanded="false">
        Master
    </a>
    <ul class="dropdown-menu shadow">
        <li>
            <a class="dropdown-item {{ request()->routeIs('admin.executives.*') ? 'active' : '' }}"
               href="{{ route('admin.executives.index') }}">Executive</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs('admin.banks.*') ? 'active' : '' }}"
               href="{{ route('admin.banks.index') }}">Bank</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs('admin.sessions.*') ? 'active' : '' }}"
               href="{{ route('admin.sessions.index') }}">Session</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs('admin.admission.rfid-cards.*') ? 'active' : '' }}"
               href="{{ route('admin.admission.rfid-cards.index') }}">RFID Card</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs('admin.trainers.*') ? 'active' : '' }}"
               href="{{ route('admin.trainers.index') }}">Trainer</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs('admin.account-heads.*') ? 'active' : '' }}"
               href="{{ route('admin.account-heads.index') }}">Accounts Head</a>
        </li>
    </ul>
</li>
