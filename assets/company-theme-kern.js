(() => {
    const navigation = document.getElementById('kern-navigation');
    const menuToggle = document.querySelector('.kern-menu-toggle');
    if (navigation && menuToggle) {
        menuToggle.addEventListener('click', () => {
            const isOpen = navigation.classList.toggle('is-open');
            menuToggle.setAttribute('aria-expanded', String(isOpen));
        });
    }

    const messages = document.querySelectorAll('[data-pharmacy-sign-message], [data-pharmacy-sign-copy]');
    if (!messages.length) return;
    const sign = document.querySelector('.kern-cross');
    const companyName = sign?.getAttribute('data-company-name') || '';
    const language = sign?.getAttribute('data-site-language') || 'nl';
    const dateFormatter = new Intl.DateTimeFormat('nl-BE', { day: '2-digit', month: '2-digit', year: 'numeric' });
    const timeFormatter = new Intl.DateTimeFormat('nl-BE', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
    const weekdayCodes = {
        nl: ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'],
        fr: ['di', 'lu', 'ma', 'me', 'je', 've', 'sa'],
        en: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
        de: ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'],
    };
    const weekdays = weekdayCodes[language] || weekdayCodes.nl;
    const updateSign = () => {
        const now = new Date();
        const message = `${weekdays[now.getDay()]} ${dateFormatter.format(now)}  ·  ${timeFormatter.format(now)}  ·  ${companyName}  ·  `;
        messages.forEach((element) => { element.textContent = message; });
    };
    updateSign();
    window.setInterval(updateSign, 1000);
})();
