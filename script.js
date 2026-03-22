// JavaScript for Sidebar Navigation (Multi-Page App)
document.addEventListener('DOMContentLoaded', function() {
    // Get the current page's filename (e.g., "index.php")
    const currentPage = window.location.pathname.split('/').pop();

    const navLinks = document.querySelectorAll('.sidebar-nav-link');

    navLinks.forEach(link => {
        const linkPage = link.getAttribute('href');

        // Check if the link's href matches the current page's filename
        if (linkPage === currentPage) {
            link.classList.add('active');
        } else {
            link.classList.remove('active');
        }
    });
});
