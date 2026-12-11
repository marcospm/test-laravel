@extends('layouts.app')

@php
    $v = fn ($k, $def = '') => old($k, $d[$k] ?? $def);
    $titulo = $modo === 'nuevo' ? 'Nuevo turno extra' : 'Editar turno extra';
    $esLocal = $origen === 'local';
@endphp

@section('title', $titulo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>{{ $titulo }}</h1>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $modo === 'nuevo' ? route('turnos-extra.store') : route('turnos-extra.update', $ref) }}" id="te-form">
            @csrf
            @include('turnos-extra._campos')
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">{{ $modo === 'nuevo' ? 'Publicar y avisar' : 'Guardar cambios' }}</button>
                <a href="{{ $ref ? route('turnos-extra.show', $ref) : route('turnos-extra.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
@include('turnos-extra._campos-js')
@endpush
