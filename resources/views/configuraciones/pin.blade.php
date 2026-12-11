@extends('layouts.app')

@section('title', 'Configuraciones · PIN')

@section('content')
<div class="container" style="max-width:28rem">
    <div class="config-pin-gate">
        <h1>Configuraciones</h1>
        <p class="text-muted">Aunque seas administrador, hace falta el PIN para entrar.</p>
        <div class="card"><div class="card-body">
            <form method="POST" action="{{ route('configuraciones.pin') }}" autocomplete="off">
                @csrf
                <input type="hidden" name="volver" value="{{ $volver }}">
                <div class="form-group"><label class="form-label" for="config-pin">PIN</label>
                    <input class="form-control" type="password" id="config-pin" name="config_pin" inputmode="numeric" autocomplete="off" maxlength="12" required autofocus></div>
                <div class="form-actions">
                    <button class="btn btn-admin">Entrar</button>
                    <a href="{{ route('dashboard') }}" class="btn btn-secondary">Volver</a>
                </div>
            </form>
        </div></div>
    </div>
</div>
@endsection
