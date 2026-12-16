{{-- Verso : tableau des grades signés par le maître, puis sa signature. --}}
<div class="back-table-wrap">
    <table class="back-table" style="--grade-row: {{ min(3.85, 34.8 / max(count($c['grade_rows']), 1)) }}mm;">
        <thead><tr><th>Grade</th><th>Obtenu le</th><th>Signature du maître</th></tr></thead>
        <tbody>
            @foreach($c['grade_rows'] as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td>{{ $row['date'] }}</td>
                    <td>
                        @if($row['date'])
                            <div class="back-sig">
                                @if(!empty($row['signature']))<img src="{{ $row['signature'] }}" alt="">@endif
                                <span>{{ $row['signer_name'] }}{{ $row['signer_grade'] ? ' — ' . $row['signer_grade'] : '' }}</span>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="back-foot">
    @if(!empty($c['signature']))<img src="{{ $c['signature'] }}" alt="">@endif
    <span>{{ $c['signer_name'] ? 'Maître ' . $c['signer_name'] : $c['signer'] }}</span>
</div>
