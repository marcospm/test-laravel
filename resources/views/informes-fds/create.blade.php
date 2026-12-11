@extends('layouts.app')

@section('title', 'Nuevo informe de fin de semana · Policía Local de Sa Pobla')

@section('content')
<div class="container" style="max-width:720px">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Nuevo informe de fin de semana</h1>
            <p class="text-muted">Elige el fin de semana (cualquier día vie–dom). Los agentes de cada turno se marcan a mano, aunque no haya cuadrante. Si hay hojas de servicio, sus textos se copian al crear.</p>
        </div>
        <a href="{{ route('informes-fds.index') }}" class="btn btn-secondary">Volver</a>
    </div>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('informes-fds.store') }}">
            @csrf
            <div class="form-group"><label for="fds-ref">Fin de semana (cualquier día)</label>
                <input id="fds-ref" type="date" name="fecha_ref" class="form-control" value="{{ old('fecha_ref', $ref) }}" required>
                <small class="text-muted">Propuesto: viernes {{ \App\Services\InformeFdsService::es($rango['viernes']) }} a domingo {{ \App\Services\InformeFdsService::es($rango['domingo']) }}. Si eliges un día laborable se usa el fin de semana siguiente.</small></div>
            <div class="form-group"><label>Idioma</label>
                <div class="fds-idioma-toggle">
                    <label class="btn btn-secondary btn-sm"><input type="radio" name="idioma" value="ca" @checked(old('idioma', 'ca') === 'ca')> Català</label>
                    <label class="btn btn-secondary btn-sm"><input type="radio" name="idioma" value="es" @checked(old('idioma') === 'es')> Castellano</label>
                </div></div>
            <div class="form-group"><label for="fds-red">Agente que redacta</label>
                <select id="fds-red" name="redactor_id" class="form-control">
                    @foreach ($plantel as $p)<option value="{{ $p->id }}" @selected((int) old('redactor_id', auth()->id()) === (int) $p->id)>{{ $p->numero_interno ?: $p->username }}{{ $p->nombre ? ' · '.$p->nombre : '' }}</option>@endforeach
                </select></div>
            <div class="form-group"><label for="fds-nom">Nombre (opcional)</label><input id="fds-nom" name="nombre" class="form-control" maxlength="200" value="{{ old('nombre') }}" placeholder="FDS dd/mm/aaaa – dd/mm/aaaa"></div>
            <button class="btn btn-primary">Crear informe</button>
        </form>
    </div></div>
</div>
@endsection
