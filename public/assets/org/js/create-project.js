document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('create-project-form');

    if (!form) return;

    const fields = [
        ['name', 'title-counter'],
        ['summary', 'summary-counter'],
        ['description', 'description-counter']
    ];

    fields.forEach(([name, counterId]) => {
        const input = form.querySelector(`[name$="[${name}]"]`);
        const counter = document.getElementById(counterId);

        if (!input || !counter) return;

        const update = () => {
            counter.textContent = `${input.value.length} characters`;
        };

        input.addEventListener('input', update);
        update();

        if (name === 'name') input.focus();
    });

    form.addEventListener('submit', () => {
        const button = document.getElementById('submit-btn');

        if (button) {
            button.disabled = true;
            button.textContent = 'Creating project...';
        }
    });
});
