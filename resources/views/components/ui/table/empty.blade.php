@props(['colspan'])

<tr>
    <td colspan="{{ $colspan }}" class="px-4 py-8 text-center text-body-sm text-on-surface-variant">
        {{ $slot }}
    </td>
</tr>
