<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Wifaq ul Madaris') }} - {{ $level }} - {{ $year }}</title>
    @include('documents.partials.exam-print-style')
    <style>
        .sheet { max-width: 297mm; }
        .toolbar { max-width: 297mm; }
        table { font-size: 13px; }
        td.photo { width: 30mm; height: 38mm; text-align: center; vertical-align: middle; color: #94a3b8; font-size: 11px; }
        .note { margin-top: 14px; font-size: 13px; }
        @page { size: A4 landscape; margin: 10mm; }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    @forelse ($groups as $gender => $rows)
        <section class="sheet">
            <header>
                @if ($tenant->logo_path)<img src="{{ asset('storage/'.$tenant->logo_path) }}" alt="">@endif
                <div><h1><bdi>{{ $tenant->name }}</bdi></h1><p><bdi>{{ $tenant->address }}</bdi></p></div>
            </header>
            <h2>
                {{ $results ? __('Wifaq results') : __('Wifaq admission list') }} — <bdi>{{ $level }}</bdi> — <bdi>{{ $year }}</bdi>
                ({{ $gender === 'male' ? __('Boys') : ($gender === 'female' ? __('Girls') : __('Gender not recorded')) }})
            </h2>
            @php($photos = ! $results && collect($rows)->contains('photoBox', true))
            <div class="scroll">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            @if ($results)<th>{{ __('Wifaq roll number') }}</th>@endif
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('Father name') }}</th>
                            @if ($results)
                                <th>{{ __('Marks obtained') }}</th>
                                <th>{{ __('Total marks') }}</th>
                                <th>{{ __('Grade') }}</th>
                                <th>{{ __('Result') }}</th>
                            @else
                                <th>{{ __('Date of birth') }}</th>
                                <th>{{ __('B-form or CNIC') }}</th>
                                <th>{{ __('Wifaq registration number') }}</th>
                                @if ($photos)<th>{{ __('Photo') }}</th>@endif
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                @if ($results)<td><bdi>{{ $row['rollNumber'] ?: '—' }}</bdi></td>@endif
                                <td><bdi>{{ $row['name'] }}</bdi></td>
                                <td><bdi>{{ $row['father'] ?: '—' }}</bdi></td>
                                @if ($results)
                                    <td>{{ $row['obtained'] ?? '—' }}</td>
                                    <td>{{ $row['total'] ?? '—' }}</td>
                                    <td><bdi>{{ $row['grade'] ?: '—' }}</bdi></td>
                                    <td>{{ \App\Support\Wifaq::outcomeName($row['outcome']) }}</td>
                                @else
                                    <td><bdi dir="ltr">{{ $row['dateOfBirth'] ?: '' }}</bdi></td>
                                    <td><bdi dir="ltr">{{ $row['bForm'] ?: '' }}</bdi></td>
                                    <td><bdi dir="ltr">{{ $row['registration'] ?: '' }}</bdi></td>
                                    @if ($photos)
                                        @if ($row['photoBox'])<td class="photo">{{ __('Paste photo') }}</td>@else<td></td>@endif
                                    @endif
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($results)
                <p class="note">{{ __('Recorded by the madrasa from the Wifaq announcement. This is not a Wifaq certificate.') }}</p>
            @else
                @if ($attach === 'bForm' || ($attach === 'bFormGirls' && $gender === 'female'))
                    <p class="note">{{ __('Attach a copy of each B-form or CNIC.') }}</p>
                @elseif ($attach === 'bFormMiddle')
                    <p class="note">{{ __('Attach a copy of each B-form or CNIC and middle school certificate.') }}</p>
                @elseif ($attach === 'hifzSanad')
                    <p class="note">{{ __('Attach a copy of each Wifaq Hifz certificate.') }}</p>
                @endif
            @endif
            <div class="signatures">
                <div>{{ __('Principal') }}</div>
                <div>{{ __('Madrasa stamp') }}</div>
            </div>
        </section>
    @empty
        <section class="sheet"><p>{{ __('Nothing to show.') }}</p></section>
    @endforelse
</body>
</html>
