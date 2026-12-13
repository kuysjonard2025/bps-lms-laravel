{{-- resources/views/emails/circulations/borrowed.blade.php --}}
@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    $patron = $circulation->patron;
    $middleInitial = $patron?->middle_name ? mb_substr(trim((string) $patron->middle_name), 0, 1) . '.' : '';
    $patronFullName = $patron
        ? Str::title(trim("{$patron->first_name} {$middleInitial} {$patron->last_name}")) . ($patron->suffix ? ' ' . Str::upper(trim((string) $patron->suffix)) : '')
        : 'Patron';

    $processor = $circulation->user ?? auth()->user();
    $processorName = 'System User';

    if ($processor) {
        if (method_exists($processor, 'getFullNameAttribute') && filled($processor->getFullNameAttribute())) {
            $processorName = Str::title((string) $processor->getFullNameAttribute());
        } else {
            $fallbackName = Str::title(trim(($processor->first_name ?? '') . ' ' . ($processor->last_name ?? '')));
            $processorName = $fallbackName !== '' ? $fallbackName : 'System User';
        }
    }

    $rawRole = $processor?->role ?? null;
    if (! filled($rawRole) && $processor && method_exists($processor, 'getRoleNames')) {
        $rawRole = $processor->getRoleNames()->first();
    }

    $processorRole = filled($rawRole)
        ? Str::title(str_replace(['-', '_'], ' ', (string) $rawRole))
        : 'System';

    $borrowedDate = $circulation->borrowed_at
        ? Carbon::parse($circulation->borrowed_at)->format('M d, Y')
        : 'N/A';

    $dueDate = $circulation->due_at
        ? Carbon::parse($circulation->due_at)->format('M d, Y')
        : 'N/A';
@endphp

<x-mail::message>
# Item Checkout Confirmation

A library item has been successfully issued to **{{ $patronFullName }}**. Here are the loan details:

- **Patron Name:** {{ $patronFullName }}
- **ID Number:** {{ $patron?->school_id ? Str::upper((string) $patron->school_id) : 'N/A' }}
- **Accession Number:** {{ $circulation->accession?->accession_number ? Str::upper((string) $circulation->accession->accession_number) : 'N/A' }}
- **Book Title:** {{ $circulation->accession?->catalog?->title ? Str::title((string) $circulation->accession->catalog->title) : 'N/A' }}
- **Borrowed Date:** {{ $borrowedDate }}
- **Due Date:** {{ $dueDate }}
- **Processed By:** {{ $processorName }}
- **Role:** {{ $processorRole }}

Please make sure the item is returned on or before the due date to avoid penalties.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>