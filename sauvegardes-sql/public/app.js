document.addEventListener('submit', (evenement) => {
    const message = evenement.target.dataset.confirmer;
    if (message && !window.confirm(message)) {
        evenement.preventDefault();
    }
});
