// Light or dark appearance (Bootstrap 5.3 colour modes). The page says what the signed-in person chose in
// Settings (data-mpp-theme: light or dark). Everything else is Light, including the sign-in, registration
// and error pages, whatever the device's setting (decided by the researcher, 22 Nov 2026).
// Loaded in <head>, before the page draws, so a dark page never flashes white.
(function () {
    var root = document.documentElement;
    function apply() {
        root.setAttribute('data-bs-theme', root.getAttribute('data-mpp-theme') === 'dark' ? 'dark' : 'light');
    }
    apply();
    // Reports always print on white paper, whatever the screen shows.
    window.addEventListener('beforeprint', function () { root.setAttribute('data-bs-theme', 'light'); });
    window.addEventListener('afterprint', apply);
})();
