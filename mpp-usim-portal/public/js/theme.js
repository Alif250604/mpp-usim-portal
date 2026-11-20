// Light or dark appearance (Bootstrap 5.3 colour modes). The page says what the person chose in
// Settings (data-mpp-theme: light, dark or device); "device" follows the phone or computer setting.
// Loaded in <head>, before the page draws, so a dark page never flashes white.
(function () {
    var root = document.documentElement;
    var choice = root.getAttribute('data-mpp-theme');
    var query = window.matchMedia('(prefers-color-scheme: dark)');
    function apply() {
        var dark = choice === 'dark' || (choice !== 'light' && query.matches);
        root.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
    }
    apply();
    if (query.addEventListener) { query.addEventListener('change', apply); }
    // Reports always print on white paper, whatever the screen shows.
    window.addEventListener('beforeprint', function () { root.setAttribute('data-bs-theme', 'light'); });
    window.addEventListener('afterprint', apply);
})();
