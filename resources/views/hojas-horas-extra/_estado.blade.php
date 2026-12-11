@php [$t, $c] = ['procesada' => ['Procesada', 'badge-success'], 'enviada' => ['Enviada', 'badge-warning'], 'borrador' => ['Borrador', 'badge-secondary']][$estado ?? ''] ?? ['Sin rellenar', 'badge-secondary']; @endphp
<span class="badge {{ $c }}">{{ $t }}</span>
