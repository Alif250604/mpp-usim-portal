// Follow the device's light or dark setting (Bootstrap 5.3 colour modes).
// Loaded in <head>, before the page draws, so a dark-mode phone never flashes white.
(function () {
    var query = window.matchMedia('(prefers-color-scheme: dark)');
    function apply() { document.documentElement.setAttribute('data-bs-theme', query.matches ? 'dark' : 'light'); }
    apply();
    if (query.addEventListener) { query.addEventListener('change', apply); }
})();
