@props([
    'order',
    'action' => true,
])
@php
    $suspended = $order->status === 'suspended';
    $due = $order->due_date;
    $overdue = ! $suspended && $due?->isPast() && ! $due->isToday();
    $name = $order->package->name.' (#'.$order->id.')';

    [$title, $message] = match (true) {
        $suspended => ['Service suspended', 'Renew now to restore it and avoid termination.'],
        $overdue => ['Payment overdue', 'Was due '.$due->diffForHumans().' ('.$due->format('d M Y').'). Renew now to avoid suspension.'],
        $due->isToday() => ['Renewal due today', 'Renew today to avoid suspension.'],
        default => ['Renewal due soon', 'Due '.$due->diffForHumans().' ('.$due->format('d M Y').'). Renew before then to avoid suspension.'],
    };
    $alert = $suspended || $overdue ? 'theme::alert.danger' : 'theme::alert.warning';
@endphp

<x-dynamic-component :component="$alert" {{ $attributes->class('vh-dashboard-alert vh-renewal-notice flex items-center justify-between') }}>
    <span>
        <strong class="vh-renewal-title">{{ $title }}</strong>
        <span class="vh-renewal-detail"><b>{{ $name }}</b> · {{ $message }}</span>
    </span>
    @if($action)
        <x-theme::button.primary href="{{ route('orders.view', $order->id) }}" wire:navigate text="Renew service" />
    @endif
</x-dynamic-component>
