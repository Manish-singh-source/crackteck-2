<script>
    document.querySelectorAll('select.searchable').forEach(el => window.Choices && new Choices(el, { shouldSort: false, itemSelectText: '', searchResultLimit: 50 }));
    // One submission per click: a second click must not book the stock twice.
    document.querySelectorAll('form[method="POST"]').forEach(f => f.addEventListener('submit', e => { if (f.dataset.sent) { e.preventDefault(); return; } f.dataset.sent = 1; }));
</script>
<script>
    // Coming back with the browser's Back button: allow the form to be sent again.
    window.addEventListener('pageshow', () => document.querySelectorAll('form[method="POST"]').forEach(f => delete f.dataset.sent));
</script>
