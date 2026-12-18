@extends('layouts.app')

@section('title', 'Attendance')

@section('content')
<div class="attendance-page">
    <h4 class="mb-4">Attendance</h4>

    <div id="attendanceStart" class="card shadow-sm border-0 mb-4">
        <div class="card-body text-center py-5">
            <p class="mb-3">Click once to start Attendance and enable sound.</p>
            <button type="button" class="btn btn-form btn-form-primary" id="attendanceStartBtn">
                Start Attendance
            </button>
        </div>
    </div>

    <div id="attendanceDesk" class="d-none">
        <form id="attendanceForm" autocomplete="off">
            @csrf
            <div class="mb-3">
                <label for="rfid" class="form-label">RFID</label>
                <input type="text" id="rfid" name="rfid" class="form-control form-control-lg"
                       placeholder="Tap a card" autocomplete="off" autofocus>
            </div>
        </form>

        <div id="attendanceResult" class="attendance-result d-none" aria-live="polite"></div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .attendance-result {
        margin-top: 1.5rem;
        padding: 1.5rem 1.25rem;
        border-radius: 0.75rem;
        text-align: center;
        font-size: 2rem;
        font-weight: 700;
        line-height: 1.3;
    }

    .attendance-result.is-success {
        background: #dcfce7;
        color: #166534;
    }

    .attendance-result.is-failure {
        background: #fee2e2;
        color: #991b1b;
    }

    .attendance-result .member-name {
        display: block;
        font-size: 1.5rem;
        margin-bottom: 0.35rem;
    }
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const startPanel = document.getElementById('attendanceStart');
    const startBtn = document.getElementById('attendanceStartBtn');
    const desk = document.getElementById('attendanceDesk');
    const form = document.getElementById('attendanceForm');
    const input = document.getElementById('rfid');
    const resultBox = document.getElementById('attendanceResult');
    const storeUrl = @json($storeUrl);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || form.querySelector('input[name="_token"]').value;

    const clips = {
        invalid_card: @json(asset('audio/attendance/invalid-card.mp3')),
        wrong_session: @json(asset('audio/attendance/wrong-session.mp3')),
        access_blocked: @json(asset('audio/attendance/access-blocked.mp3')),
        session_not_started: @json(asset('audio/attendance/session-not-started.mp3')),
        session_ended: @json(asset('audio/attendance/session-ended.mp3')),
        wrong_time: @json(asset('audio/attendance/wrong-time.mp3')),
        already_attended: @json(asset('audio/attendance/already-attended.mp3')),
        attendance_marked: @json(asset('audio/attendance/attendance-marked.mp3')),
    };

    let busy = false;
    let currentAudio = null;

    function unlockAudio() {
        const audio = new Audio(clips.attendance_marked);
        audio.volume = 0;
        audio.play().catch(function () {});
    }

    function playClip(code) {
        const src = clips[code] || clips.invalid_card;
        if (currentAudio) {
            currentAudio.pause();
        }
        currentAudio = new Audio(src);
        currentAudio.play().catch(function () {});
    }

    function showResult(data) {
        resultBox.classList.remove('d-none', 'is-success', 'is-failure');
        resultBox.classList.add(data.ok ? 'is-success' : 'is-failure');

        if (data.ok && data.member_name) {
            resultBox.innerHTML = '<span class="member-name"></span><span class="result-message"></span>';
            resultBox.querySelector('.member-name').textContent = data.member_name;
            resultBox.querySelector('.result-message').textContent = data.message;
        } else {
            resultBox.textContent = data.message;
        }
    }

    function resetDesk() {
        resultBox.classList.add('d-none');
        resultBox.textContent = '';
        input.value = '';
        input.disabled = false;
        busy = false;
        input.focus();
    }

    startBtn.addEventListener('click', function () {
        unlockAudio();
        startPanel.classList.add('d-none');
        desk.classList.remove('d-none');
        input.focus();
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
    });

    input.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();

        if (busy) {
            input.value = '';
            return;
        }

        const cardNumber = input.value.trim();
        input.value = '';

        if (cardNumber === '') {
            return;
        }

        busy = true;
        input.disabled = true;

        fetch(storeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ rfid: cardNumber }),
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }
                return response.json();
            })
            .then(function (data) {
                showResult(data);
                playClip(data.code);
                const waitMs = Math.max(0, (data.wait_seconds || 0) * 1000);
                window.setTimeout(resetDesk, waitMs);
            })
            .catch(function () {
                showResult({
                    ok: false,
                    code: 'invalid_card',
                    message: 'Invalid Card',
                    wait_seconds: {{ (int) $failWaitSeconds }},
                });
                playClip('invalid_card');
                window.setTimeout(resetDesk, {{ (int) $failWaitSeconds }} * 1000);
            });
    });
});
</script>
@endpush
