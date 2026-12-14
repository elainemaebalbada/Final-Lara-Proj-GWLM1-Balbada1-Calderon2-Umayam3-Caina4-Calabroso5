<button {{ $attributes->merge([
    'type' => 'button',
    'class' => 'aq-button-secondary'
]) }}>
    {{ $slot }}
</button>
