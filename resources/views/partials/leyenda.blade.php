<div class="cuadrante-mensual-leyenda {{ $clase ?? '' }}">
    <span class="turno-badge turno-manana">D Día 06–18</span>
    <span class="turno-badge turno-noche">N Noche 18–06</span>
    <span class="turno-badge turno-extra">E Extra (horas)</span>
    <span class="turno-badge turno-libre">L Libre de ciclo</span>
    @if (!empty($conCap))
        <span class="turno-badge turno-cap">CP Cap de Policia</span>
    @endif
    <span class="turno-badge" style="background:var(--cuad-vacaciones-bg)">V Vacaciones</span>
    <span class="turno-badge" style="background:var(--cuad-ap-bg)">AP Asuntos propios</span>
    <span class="turno-badge" style="background:var(--cuad-compensacion-bg);color:var(--cuad-compensacion-text)">DC Compensación</span>
    <span class="turno-badge" style="background:var(--cuad-baja-bg)">B Baja</span>
    <span class="turno-badge" style="background:var(--cuad-manana-bg);box-shadow:inset 0 0 0 2px var(--cuad-extra-border)" title="Día o noche que el agente hace por un turno extra">D* Extra</span>
    @if (! empty($vacantes))
        <span class="turno-badge leyenda-vacante">Vacante</span>
    @endif
    <span class="text-muted" style="font-size:0.85rem">D+N = día y noche el mismo día · D+E / E+N = turno y extra</span>
    @if (!empty($dotacion))
        <span class="leyenda-dotacion">{{ !empty($puedeCrearExtra) ? '! Menos de 3 policías. Pulsa el aviso para crear un turno extra' : '! Menos de 3 policías de servicio en Día o Noche' }}</span>
    @endif
</div>
