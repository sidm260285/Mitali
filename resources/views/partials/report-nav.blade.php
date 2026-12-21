@php
    $reportActive = request()->routeIs('admin.report.*');
@endphp

<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ $reportActive ? 'active' : '' }}" href="#" role="button"
       data-bs-toggle="dropdown" aria-expanded="false">
        Report
    </a>
    <ul class="dropdown-menu shadow">
        <li>
            <a class="dropdown-item {{ request()->routeIs('admin.report.business') ? 'active' : '' }}"
               href="{{ route('admin.report.business') }}">Business</a>
        </li>
        <li>
            <a class="dropdown-item {{ request()->routeIs('admin.report.session') ? 'active' : '' }}"
               href="{{ route('admin.report.session') }}">Session</a>
        </li>
    </ul>
</li>
