<script>
(function () {
    var f = document.getElementById('te-form'), mun = document.getElementById('te-mun');
    function act() {
        var modo = (f.querySelector('input[name=modalidad]:checked') || {}).value;
        var local = !mun || /^\s*(sa pobla)?\s*$/i.test(mun.value);
        f.querySelectorAll('[data-modo]').forEach(function (el) { el.style.display = el.getAttribute('data-modo') === modo ? '' : 'none'; });
        f.querySelectorAll('[data-solo=otro]').forEach(function (el) { el.style.display = (!local && modo === 'rango') ? '' : 'none'; });
    }
    f.addEventListener('change', act); if (mun) mun.addEventListener('input', act); act();
    f.addEventListener('submit', function () { f.querySelector('button[type=submit]').disabled = true; });
})();
</script>
