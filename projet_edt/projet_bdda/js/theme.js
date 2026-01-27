

// Tailwind Configuration
tailwind.config = {
    darkMode: 'class',
}

// Theme Manager - Dark Mode Enforced
const ThemeManager = {
    // Initialize theme system
    init() {
        this.forceDarkMode();
        this.setupMobileMenu();
        this.setupMenuCloseOnNavClick();
        this.initializeLucideIcons();
    },

    // Force dark mode on all devices
    forceDarkMode() {
        const html = document.documentElement;
        html.classList.add('dark');
        localStorage.setItem('examPlatform_theme', 'dark');
        console.log('✓ Dark mode enforced');
    },

    // Setup mobile menu toggle
    setupMobileMenu() {
        const mobileMenuButton = document.getElementById('mobile-menu-button');
        const mobileMenu = document.getElementById('mobile-menu');
        
        if (mobileMenuButton && mobileMenu) {
            mobileMenuButton.addEventListener('click', (e) => {
                e.stopPropagation();
                mobileMenu.classList.toggle('hidden');
                console.log('Menu toggled');
            });
            
            // Close menu when clicking outside
            document.addEventListener('click', (e) => {
                if (!mobileMenu.contains(e.target) && !mobileMenuButton.contains(e.target)) {
                    mobileMenu.classList.add('hidden');
                }
            });
        }
    },

    // Close mobile menu when navigation link is clicked
    setupMenuCloseOnNavClick() {
        const mobileMenu = document.getElementById('mobile-menu');
        const navLinks = mobileMenu?.querySelectorAll('a');
        
        if (navLinks) {
            navLinks.forEach(link => {
                link.addEventListener('click', () => {
                    mobileMenu.classList.add('hidden');
                });
            });
        }
    },

    // Initialize and render Lucide Icons
    initializeLucideIcons() {
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
            console.log('✓ Icons initialized');
        }
    }
};

// ============================================
// INITIALIZATION
// ============================================

// Initialize when DOM is fully loaded
document.addEventListener('DOMContentLoaded', () => {
    ThemeManager.init();
});

// Fallback: Initialize immediately if DOM is already loaded
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        ThemeManager.init();
    });
} else {
    ThemeManager.init();
}