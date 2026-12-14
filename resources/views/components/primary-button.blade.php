<button {{ $attributes->merge([
    'type' => 'submit',
    'class' => 'aq-button-primary'
]) }}>
    {{ $slot }}
</button>
