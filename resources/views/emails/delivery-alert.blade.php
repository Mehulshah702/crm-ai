<div style="font-family: Arial, sans-serif; font-size: 14px; color: #222">
    <p>SetuCRM found webhook delivery problems:</p>
    <table cellpadding="6" style="border-collapse: collapse">
        @foreach ($alerts as $a)
            <tr style="border-bottom: 1px solid #ddd">
                <td><b>{{ $a['company'] }}</b></td>
                <td>{{ $a['problem'] }}</td>
                <td>{{ $a['detail'] }}</td>
            </tr>
        @endforeach
    </table>
    <p><a href="{{ $url }}">Open Delivery health</a></p>
    <p style="color: #777; font-size: 12px">You get this at most once an hour per company and problem.</p>
</div>
