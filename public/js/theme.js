// Dimuat sebelum halaman digambar agar tema tidak berkedip. Berkas terpisah karena CSP melarang skrip sebaris.
(function () {
    var t = null;
    try { t = localStorage.getItem('theme'); } catch (e) { /* penyimpanan dinonaktifkan */ }
    document.documentElement.dataset.bsTheme = t || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    document.documentElement.classList.add('js');
})();
