@extends('pdf.layout')

@php
    $time = fn (string $value) => \Carbon\CarbonImmutable::parse($value)->format('g:i A');
    $date = fn (string $value) => \Carbon\CarbonImmutable::parse($value);
@endphp

@section('title', "Shift schedule, {$period}")
@section('styles')
    .schedule { table-layout: fixed; }
    .schedule th, .schedule td { border-left: 0.5pt solid #ddd6c8; }
    .schedule th:first-child, .schedule td:first-child { width: 19%; border-left: 0; }
    .off { background: #f4f0e6; color: #6b6456; }
    .none { color: #6b6456; }
    .small { font-size: 7pt; }
@endsection
@section('footer', "{$company}. Shift schedule, {$period}")

@section('content')
    <h1>{{ $company }}</h1>
    <p>Shift schedule{{ $department === null ? '' : ", {$department}" }}: {{ $period }}</p>
    <div class="rule"></div>
    <table class="schedule">
        <thead>
            <tr>
                <th>Name</th>
                @foreach ($dates as $day)
                    <th>
                        {{ $date($day)->format('D j M') }}
                        @if ($holidays->has($day))
                            <div class="small muted">{{ $holidays->get($day)->name }}</div>
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($employees as $employee)
                <tr>
                    <td>
                        {{ $employee->listName() }}
                        @if ($employee->position !== null)
                            <div class="small muted">{{ $employee->position->title }}</div>
                        @endif
                    </td>
                    @foreach ($days[$employee->id] as $day)
                        @if ($day === null)
                            <td></td>
                        @elseif ($day->leaveName !== null && ! $day->isHalfDayLeave)
                            {{-- The kind of leave is private, and this is posted on a wall. --}}
                            <td class="off">On leave</td>
                        @elseif (! $day->hasShift())
                            <td class="none">No shift</td>
                        @elseif ($day->isRestDay)
                            <td class="off">Rest day</td>
                        @else
                            <td>
                                {{ $day->shiftName }}
                                <div class="small">{{ $time($day->startsAt) }} to {{ $time($day->endsAt) }}</div>
                            </td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
