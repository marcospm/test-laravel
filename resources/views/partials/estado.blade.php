@php [$etq, $cls] = \App\Support\Ausencias::ESTADOS[$estado] ?? [$estado, 'badge-secondary']; @endphp
<span class="badge {{ $cls }}">{{ $etq }}</span>
