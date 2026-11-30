(() => {
    const profile = document.querySelector('.profile-page #profile');
    if (!profile) return;

    for (const action of profile.querySelectorAll('[aria-disabled="true"]')) {
        action.addEventListener('click', event => event.preventDefault());
    }

    for (const image of profile.querySelectorAll('figure[data-profile-fallback] > img')) {
        const fallback = () => {
            if (!image.isConnected) return;
            const placeholder = image.parentElement.dataset.profileFallback;
            if (placeholder && image.getAttribute('src') !== placeholder) {
                image.src = placeholder;
            }
        };
        image.addEventListener('error', fallback, {once: true});
        if (image.complete && image.naturalWidth === 0) fallback();
    }

})();
