// Keep ordinary server-rendered forms responsive without changing submitted values.
function preparePage() {
    document.querySelectorAll('form[data-submitting]').forEach(form => {
        delete form.dataset.submitting;
        form.querySelectorAll('[aria-busy="true"]').forEach(button => button.removeAttribute('aria-busy'));
    });
    document.querySelector('[data-validation-summary]')?.focus();
}
document.addEventListener('submit', event => {
    const form = event.target;
    if (form.method.toLowerCase() !== 'post' || event.defaultPrevented) return;
    const uploadBudget = form.querySelector('[data-upload-budget]');
    if (uploadBudget) {
        const oversizedDocument = [...form.querySelectorAll('input[name="technical_documents[]"]')].some(input => [...input.files].some(file => file.size > 2 * 1024 * 1024));
        if (oversizedDocument) {
            event.preventDefault();
            uploadBudget.textContent = 'Each technical document must be under 2 MB. Choose a smaller file and attach it again.';
            uploadBudget.focus();
            return;
        }
        const bytes = [...form.querySelectorAll('input[type=file]')].flatMap(input => [...input.files]).reduce((sum, file) => sum + file.size, 0);
        if (bytes > 6 * 1024 * 1024) { event.preventDefault(); uploadBudget.textContent = 'Keep photos and technical documents under 6 MB combined. Upload fewer files at a time.'; uploadBudget.focus(); return; }
        uploadBudget.textContent = '';
    }
    if (form.dataset.submitting) { event.preventDefault(); return; }
    const button = event.submitter;
    const otherUnsaved = [...document.querySelectorAll('form[data-dirty]')].some(item => item !== form);
    if (otherUnsaved && !window.confirm('You have unsaved changes. Continue without saving them?')) { event.preventDefault(); return; }
    if (button?.dataset.confirm && !window.confirm(button.dataset.confirm)) { event.preventDefault(); return; }
    delete form.dataset.dirty;
    form.dataset.submitting = 'true';
    button?.setAttribute('aria-busy', 'true');
});
window.addEventListener('pageshow', preparePage);
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', preparePage);
else preparePage();

for (const eventName of ['input', 'change']) document.addEventListener(eventName, event => {
    const form = event.target.closest('form[data-track-changes]');
    if (form) form.dataset.dirty = 'true';
});
window.addEventListener('beforeunload', event => {
    if (document.querySelector('form[data-dirty]')) { event.preventDefault(); event.returnValue = ''; }
});

// Prepare product photos before sending them; evidence documents are never transformed.
document.addEventListener('change', async event => {
    const input = event.target;
    if (!input.matches('input[data-product-images]')) return;
    const status = document.querySelector('[data-image-status]');
    const chosen = [...input.files];
    const selection = (Number(input.dataset.selection) || 0) + 1;
    input.dataset.selection = String(selection);
    if (!chosen.length) { input.setCustomValidity(''); status.textContent = ''; return; }
    input.setCustomValidity('Please wait while the photos are prepared.');
    status.textContent = 'Preparing your photos for upload…';
    try {
        if (chosen.length + Number(input.dataset.activeImages) > 5) throw new Error('Keep at most five photos in this listing.');
        const prepared = new DataTransfer();
        let total = 0;
        for (const file of chosen) {
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) throw new Error('Choose JPG, PNG or WebP photos.');
            if (file.size > 20 * 1024 * 1024) throw new Error('Choose original photos smaller than 20 MB.');
            const bitmap = await createImageBitmap(file);
            try {
                const ratio = Math.min(1, 1800 / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(bitmap.width * ratio));
                canvas.height = Math.max(1, Math.round(bitmap.height * ratio));
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.82));
                if (!blob || blob.size > 2 * 1024 * 1024) throw new Error('A photo could not be prepared under 2 MB. Choose a smaller image.');
                total += blob.size;
                if (total > 6 * 1024 * 1024) throw new Error('Prepared photos exceed 6 MB. Upload fewer photos at a time.');
                prepared.items.add(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.webp', {type: blob.type}));
            } finally { bitmap.close(); }
        }
        if (input.dataset.selection !== String(selection)) return;
        input.files = prepared.files;
        input.setCustomValidity('');
        status.textContent = `${chosen.length} ${chosen.length === 1 ? 'photo' : 'photos'} ready (${Math.ceil(total / 1024)} KB). Save to upload.`;
    } catch (error) {
        if (input.dataset.selection !== String(selection)) return;
        input.setCustomValidity(error.message || 'Unable to prepare photos. Choose smaller images.');
        status.textContent = input.validationMessage;
    }
});

function prepareVoiceSearch() {
    const panel = document.querySelector('[data-voice-search]');
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!panel || !Recognition || !panel.hidden) return;

    const start = panel.querySelector('[data-voice-start]');
    const status = panel.querySelector('[data-voice-status]');
    const review = panel.querySelector('[data-voice-review]');
    const transcript = panel.querySelector('#voice-search-transcript');
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'button button-secondary';
    cancel.textContent = 'Cancel listening';
    cancel.hidden = true;
    start.after(cancel);
    let activeRecognition = null;
    let listeningTimeout;
    const finishListening = () => {
        clearTimeout(listeningTimeout);
        activeRecognition = null;
        start.disabled = false;
        cancel.hidden = true;
    };
    cancel.addEventListener('click', () => {
        const recognition = activeRecognition;
        finishListening();
        status.textContent = 'Voice search cancelled. You can type your search instead.';
        recognition?.abort();
        start.focus();
    });
    panel.hidden = false;

    start.addEventListener('click', () => {
        const recognition = new Recognition();
        activeRecognition = recognition;
        recognition.lang = 'en-NG';
        recognition.onresult = event => {
            if (activeRecognition !== recognition) return;
            transcript.value = event.results[0][0].transcript.trim().slice(0, 100);
            review.hidden = false;
            status.textContent = '';
            transcript.focus();
        };
        recognition.onerror = () => {
            if (activeRecognition !== recognition) return;
            status.textContent = 'Voice search is unavailable. Try again or type in the catalog search.';
            finishListening();
        };
        recognition.onend = () => {
            if (activeRecognition !== recognition) return;
            finishListening();
            if (status.textContent === 'Listening…') status.textContent = 'No speech captured. Try again or type your search.';
        };
        start.disabled = true;
        cancel.hidden = false;
        status.textContent = 'Listening…';
        try {
            recognition.start();
            listeningTimeout = setTimeout(() => {
                if (activeRecognition !== recognition) return;
                finishListening();
                status.textContent = 'No speech captured. Try again or type your search.';
                recognition.abort();
            }, 15000);
        } catch {
            finishListening();
            status.textContent = 'Voice search could not start. Try again or type your search.';
        }
    });

    panel.querySelector('[data-voice-apply]').addEventListener('click', () => {
        const query = transcript.value.trim();
        if (!query) {
            transcript.focus();
            return;
        }
        const search = document.querySelector('#material-search');
        search.value = query;
        search.dispatchEvent(new Event('input', { bubbles: true }));
        review.hidden = true;
        search.focus();
    });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', prepareVoiceSearch);
else prepareVoiceSearch();
