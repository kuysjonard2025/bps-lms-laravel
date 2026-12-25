{{-- resources/views/emails/overdue-notice.blade.php --}}
@php
    use Illuminate\Support\Str;

    $patronName = trim(($circulation->patron?->first_name ?? '') . ' ' . ($circulation->patron?->last_name ?? ''));
    $displayPatron = $patronName !== '' ? Str::title($patronName) : 'Valued Patron';
    $displayTitle = $circulation->accession?->catalog?->title
        ? Str::title($circulation->accession->catalog->title)
        : 'Unknown Title';
    $accessionNumber = $circulation->accession?->accession_number
        ? Str::upper((string) $circulation->accession->accession_number)
        : 'N/A';
    $dueDate = $circulation->due_at ? $circulation->due_at->format('M d, Y') : 'N/A';
    $overdueFor = $circulation->due_at ? $circulation->due_at->diffForHumans(now(), true) : 'N/A';
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Overdue Library Notice</title>
</head>
<body style="margin:0; padding:0; background-color:#F4F8FC; font-family: Arial, sans-serif; color:#1E293B;">
    <table width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px;">
        <tr>
            <td align="center">
                <table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background-color:#FFFFFF; border:1px solid #E6EEF7; border-radius:16px; overflow:hidden;">
                    <tr>
                        <td style="background-color:#4D9EFF; padding:20px 24px; color:#FFFFFF;">
                            <h1 style="margin:0; font-size:18px; font-weight:700;">Overdue Library Notice</h1>
                            <p style="margin:4px 0 0; font-size:12px; opacity:0.9;">BPS Library Management System</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px; font-size:14px; line-height:1.6; color:#334155;">
                            <p style="margin-top:0;">Hello <strong>{{ $displayPatron }}</strong>,</p>
                            <p>This is a friendly reminder that the following library item borrowed under your account is now overdue:</p>

                            <table width="100%" cellpadding="10" cellspacing="0" style="background-color:#F4F8FC; border:1px solid #E6EEF7; border-radius:12px; margin:16px 0; font-size:13px;">
                                <tr>
                                    <td style="color:#64748B; width:130px;"><strong>Title</strong></td>
                                    <td style="color:#1E293B;">{{ $displayTitle }}</td>
                                </tr>
                                <tr>
                                    <td style="color:#64748B;"><strong>Accession #</strong></td>
                                    <td style="color:#1E293B; font-family:monospace;">{{ $accessionNumber }}</td>
                                </tr>
                                <tr>
                                    <td style="color:#64748B;"><strong>Due Date</strong></td>
                                    <td style="color:#FF6B52; font-weight:700;">{{ $dueDate }} ({{ $overdueFor }} overdue)</td>
                                </tr>
                            </table>

                            <p>Please return the item to the library desk as soon as possible to avoid additional penalties. If you have already returned this item, please disregard this notice.</p>
                            <p style="margin-bottom:0;">Thank you,<br><strong>Library Staff</strong></p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
