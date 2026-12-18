@php
    $prefix = auth()->user()->isAdmin() ? 'admin' : 'executive';
@endphp

<li class="nav-item">
    <a class="nav-link {{ request()->routeIs($prefix.'.attendance.*') ? 'active' : '' }}"
       href="{{ route($prefix.'.attendance.index') }}">Attendance</a>
</li>
