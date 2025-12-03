document.addEventListener('DOMContentLoaded', function() {
    const btnShow = document.getElementById('show-sidebar');
    const sidebar = document.getElementById('sidebar');
    const closeBtn = document.getElementById('close-sidebar');
    const openProfile = document.getElementById('open-profile-modal');

    function openSidebar() {
        sidebar.classList.add('open');
        sidebar.setAttribute('aria-hidden', 'false');
        if (btnShow) btnShow.style.display = 'none';
    }
    function closeSidebar() {
        sidebar.classList.remove('open');
        sidebar.setAttribute('aria-hidden', 'true');
        if (btnShow) btnShow.style.display = '';
    }

    btnShow?.addEventListener('click', function(e){ e.preventDefault(); openSidebar(); });
    closeBtn?.addEventListener('click', function(){ closeSidebar(); });

    // Close when clicking outside (small screens)
    document.addEventListener('click', function(e){
        if (!sidebar) return;
        if (!sidebar.classList.contains('open')) return;
        if (sidebar.contains(e.target) || (btnShow && btnShow.contains(e.target))) return;
        closeSidebar();
    });

    // Open profile modal
    openProfile?.addEventListener('click', function(e){
        e.preventDefault();
        const modalEl = document.getElementById('modalPerfil');
        const modal = new bootstrap.Modal(modalEl);
        // Optionally prefill fields with current values using data attributes or a fetch
        modal.show();
        // Close sidebar and restore toggle button (modal has its own close button)
        closeSidebar();
    });
});
