(function (init) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(function () {
    const audio = document.getElementById('inputAutoAudio');
    const extract = document.getElementById('inputAudioOnly');
    function audioOn() {
        return !!((audio && audio.checked) || (extract && extract.checked));
    }
    window.avResolutionsLocked = audioOn;

    const panel = document.getElementById('resolutionPanel');
    if (!panel) {
        return;
    }
    const boxes = Array.from(panel.querySelectorAll('input[type="checkbox"]'));
    const controls = boxes.concat(Array.from(panel.querySelectorAll('#qualityPreset')));
    const disabledByLock = new Set();

    function syncResolutionLock() {
        const locked = audioOn();
        controls.forEach(function (control) {
            if (locked && !control.disabled) {
                disabledByLock.add(control);
                control.disabled = true;
            } else if (!locked && disabledByLock.delete(control)) {
                control.disabled = false;
            }
        });
        panel.classList.toggle('resolutions-locked', locked);
        if (locked) {
            panel.setAttribute('aria-disabled', 'true');
            panel.title = panel.dataset.audioHint;
        } else {
            panel.removeAttribute('aria-disabled');
            panel.removeAttribute('title');
        }
    }

    // The queue and file upload builders explicitly read :checked even on disabled inputs.
    const $ = window.jQuery;
    if ($ && $.fn && $.fn.is) {
        const originalIs = $.fn.is;
        $.fn.is = function (selector) {
            if (selector === ':checked' && this.length === 1 && boxes.includes(this[0]) && audioOn()) {
                return false;
            }
            return originalIs.apply(this, arguments);
        };
    }

    document.addEventListener('change', function (event) {
        if (event.target === extract || event.target.name === 'format') {
            syncResolutionLock();
        } else if (event.target.id === 'qualityPreset') {
            setTimeout(syncResolutionLock, 0);
        }
    });
    syncResolutionLock();
    setTimeout(syncResolutionLock, 0);
});
