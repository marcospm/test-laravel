<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<style>
#mapa-leaflet { height: 60vh; min-height: 320px; border-radius: 8px; z-index: 0; }
.mapa-pin { background: transparent; border: none; }
.mapa-pin span { display: inline-block; padding: 2px 5px; border-radius: 6px; color: #fff; font: 700 11px/1.2 Arial, sans-serif; border: 2px solid #fff; box-shadow: 0 1px 4px rgba(0,0,0,.4); white-space: nowrap; }
.mapa-pin.cerrado span { opacity: .55; }
.mapa-layout { display: grid; grid-template-columns: 1fr 360px; gap: 1rem; align-items: start; }
.mapa-layout > * { min-width: 0; }
@media (max-width: 960px) { .mapa-layout { grid-template-columns: 1fr; } #mapa-leaflet { height: 50vh; } }
.mapa-lista { max-height: 60vh; overflow: auto; }
.mapa-item { border-left: 4px solid #64748b; padding: .5rem .6rem; margin-bottom: .5rem; background: #f8fafc; border-radius: 6px; }
.mapa-chips { display: flex; flex-wrap: wrap; gap: .35rem; }
.mapa-chip { display: inline-flex; align-items: center; gap: .3rem; padding: .2rem .5rem; border-radius: 999px; border: 1px solid #cbd5e1; font-size: .8rem; background: #fff; cursor: pointer; }
.mapa-chip input { margin: 0; }
.mapa-chip i { width: .7rem; height: .7rem; border-radius: 50%; display: inline-block; }
</style>
