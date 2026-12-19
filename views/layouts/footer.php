</div><!-- /.main-container -->

<footer class="app-footer">
    &copy; <?php echo date('Y'); ?> <strong>PT Orela Shipyard</strong> — Sistem Informasi Manajemen Inventory &amp; Supply Chain (ORELA-STOCK).
</footer>

<script>
    const themeBtn = document.getElementById('toggleThemeBtn');
    if (localStorage.getItem('orela_theme') === 'dark') {
        document.body.classList.add('dark-mode');
    }

    if (themeBtn) {
        themeBtn.addEventListener('click', () => {
            document.body.classList.toggle('dark-mode');
            const isDark = document.body.classList.contains('dark-mode');
            localStorage.setItem('orela_theme', isDark ? 'dark' : 'light');
        });
    }
</script>
</body>
</html>