document.addEventListener('DOMContentLoaded', () => {
    // Mobile sidebar toggle
    const mobileToggle = document.getElementById('mobile-toggle');
    const sidebarToggle = document.getElementById('sidebar-toggle');
    const sidebar = document.querySelector('.sidebar-menu');
    const mainContent = document.querySelector('.main-content');

    const toggleSidebar = (e) => {
        if (e) e.preventDefault();
        sidebar.classList.toggle('show');
        if (window.innerWidth > 768) {
            if (sidebar.style.transform === 'translateX(-100%)') {
                sidebar.style.transform = 'translateX(0)';
                mainContent.style.marginLeft = '240px';
            } else {
                sidebar.style.transform = 'translateX(-100%)';
                mainContent.style.marginLeft = '0';
            }
        }
    };

    if (mobileToggle) mobileToggle.addEventListener('click', toggleSidebar);
    if (sidebarToggle) sidebarToggle.addEventListener('click', toggleSidebar);

    // Search Engine Switcher
    const searchTypes = document.querySelectorAll('input[name="type"]');
    const searchForm = document.getElementById('search-form');
    const searchInput = document.getElementById('search-input');
    const searchBtn = document.getElementById('search-btn');

    let currentAction = 'https://www.baidu.com/s';
    let currentParam = 'wd';

    searchTypes.forEach(radio => {
        radio.addEventListener('change', (e) => {
            const val = e.target.value;
            const placeholder = e.target.getAttribute('data-placeholder');
            const id = e.target.id;
            
            searchInput.placeholder = placeholder;
            
            if (id === 'type-baidu') {
                currentAction = 'https://www.baidu.com/s';
                currentParam = 'wd';
            } else if (id === 'type-google') {
                currentAction = 'https://www.google.com/search';
                currentParam = 'q';
            } else if (id === 'type-bing') {
                currentAction = 'https://cn.bing.com/search';
                currentParam = 'q';
            } else if (id === 'type-zhihu') {
                currentAction = 'https://www.zhihu.com/search';
                currentParam = 'q';
                // zhihu also needs type=content, we can append it in action or hidden input
            } else if (id === 'type-zhannei') {
                currentAction = 'local';
            }
        });
    });

    searchForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const query = searchInput.value.trim();
        if (!query) return;

        if (currentAction === 'local') {
            // Filter local cards
            const term = query.toLowerCase();
            document.querySelectorAll('.col-sm-3').forEach(col => {
                const a = col.querySelector('a');
                if (!a) return;
                const name = (a.getAttribute('data-name') || '').toLowerCase();
                const desc = (a.getAttribute('data-desc') || '').toLowerCase();
                if (name.includes(term) || desc.includes(term)) {
                    col.style.display = '';
                } else {
                    col.style.display = 'none';
                }
            });
            // Hide empty categories
            document.querySelectorAll('.sites-area h4').forEach(h4 => {
                let hasVisible = false;
                let next = h4.nextElementSibling;
                if (next && next.classList.contains('row')) {
                    const cols = next.querySelectorAll('.col-sm-3');
                    cols.forEach(col => {
                        if (col.style.display !== 'none') hasVisible = true;
                    });
                    next.style.display = hasVisible ? '' : 'none';
                }
                h4.style.display = hasVisible ? '' : 'none';
            });
        } else {
            // External search
            let url = currentAction + '?' + currentParam + '=' + encodeURIComponent(query);
            if (currentAction.includes('zhihu.com')) {
                url = 'https://www.zhihu.com/search?type=content&q=' + encodeURIComponent(query);
            }
            window.open(url, '_blank');
        }
    });

    // Smooth scroll for sidebar links
    document.querySelectorAll('.smooth').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            const targetId = this.getAttribute('href');
            if (targetId.startsWith('#')) {
                e.preventDefault();
                const target = document.querySelector(targetId);
                if (target) {
                    const offsetTop = target.getBoundingClientRect().top + window.scrollY - 90; // account for navbar
                    window.scrollTo({
                        top: offsetTop,
                        behavior: 'smooth'
                    });
                }
                // highlight active
                document.querySelectorAll('.main-menu li').forEach(li => li.classList.remove('active'));
                this.parentElement.classList.add('active');
                
                // close sidebar on mobile
                if (window.innerWidth <= 768) {
                    sidebar.classList.remove('show');
                }
            }
        });
    });
    
    // Set first menu item active
    const firstMenu = document.querySelector('.main-menu li');
    if(firstMenu && !firstMenu.classList.contains('submit-tag')) {
        firstMenu.classList.add('active');
    }

    const clockTime = document.getElementById('clock-time');
    const clockDate = document.getElementById('clock-date');
    const clockLunar = document.getElementById('clock-lunar');
    const clockHoliday = document.getElementById('clock-holiday');

    function updateClock() {
        if (!clockTime || !clockDate) {
            return;
        }
        const now = new Date();
        const time = now.toLocaleTimeString('zh-CN', { hour12: false });
        const date = now.toLocaleDateString('zh-CN', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            weekday: 'long'
        });
        clockTime.textContent = time;
        clockDate.textContent = date;

        if (clockLunar) {
            try {
                const lunar = new Intl.DateTimeFormat('zh-CN-u-ca-chinese', {
                    month: 'long',
                    day: 'numeric'
                }).format(now);
                clockLunar.textContent = '农历 ' + lunar;
            } catch (error) {
                clockLunar.textContent = '农历 暂不可用';
            }
        }

        if (clockHoliday) {
            const dateStr = now.toISOString().slice(0, 10);
            try {
                if (window.chineseDays && typeof window.chineseDays.getDayDetail === 'function') {
                    const detail = window.chineseDays.getDayDetail(dateStr);
                    if (detail && detail.name) {
                        clockHoliday.textContent = detail.name;
                        clockHoliday.className = 'holiday-badge ' + (detail.work ? 'work' : 'rest');
                        clockHoliday.style.display = 'inline-block';
                    } else {
                        clockHoliday.style.display = 'none';
                    }
                } else {
                    clockHoliday.style.display = 'none';
                }
            } catch (error) {
                clockHoliday.style.display = 'none';
            }
        }
    }

    updateClock();
    setInterval(updateClock, 1000);
});
