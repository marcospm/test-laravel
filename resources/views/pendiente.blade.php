@extends('layouts.app')

@section('title', $titulo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="flex-wrap:wrap;gap:0.75rem">
        <h1>{{ $titulo }}</h1>
        <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
    </div>
    <div class="card"><div class="card-body">
        <p>Este apartado todavía no está disponible en la nueva versión. Mientras tanto, sigue usando la aplicación anterior.</p>
    </div></div>
</div>
@endsection
