(function (init) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(function () {
    const select = document.getElementById('qualityPreset');
    const description = document.getElementById('qualityPresetDesc');
    if (!select || !description) {
        return;
    }

    const automatic = select.dataset.automatic === '1';
    const tiles = document.getElementById('automaticOptions');
    if (automatic) {
        if (!tiles || getComputedStyle(tiles).display === 'none') {
            return;
        }
        tiles.before(select.parentElement);
    }
    const ids = automatic
        ? ['inputAutoHLS', 'inputAutoMP4', 'inputAutoWebm', 'inputAutoAudio']
        : ['inputHLS', 'inputLow', 'inputSD', 'inputHD', 'inputAudioOnly'];
    const boxes = ids.map(id => document.getElementById(id))
        .filter(box => box && (!automatic || tiles.contains(box)));
    let applying = false;

    function available(box) {
        if (box.matches(':disabled') || box.closest('[hidden]')) {
            return false;
        }
        // Check the control and its label independently of the active uploader tab.
        return [box, box.closest(automatic ? '.input-container' : 'label')].every(function (element) {
            if (!element) {
                return true;
            }
            const style = getComputedStyle(element);
            return style.display !== 'none' && style.visibility !== 'hidden';
        });
    }

    function targets(option) {
        const ids = (option.dataset.targets || '').split(' ');
        return boxes.filter(box => ids.includes(box.id) && available(box));
    }

    function matches(option) {
        const selected = targets(option);
        return selected.length > 0 && boxes.every(box => box.checked === selected.includes(box));
    }

    function show(option) {
        select.value = option.value;
        description.textContent = option.dataset.description;
    }

    const custom = select.options[0];
    const presets = Array.from(select.options).slice(1).filter(function (option) {
        if (!targets(option).length) {
            option.remove();
            return false;
        }
        return true;
    });
    if (!presets.length) {
        select.parentElement.hidden = true;
        return;
    }

    show(presets.find(matches) || custom);
    select.parentElement.hidden = false;

    select.addEventListener('change', function () {
        const option = select.selectedOptions[0];
        if (!option || option === custom) {
            show(custom);
            return;
        }
        const selected = targets(option);
        if (!selected.length || boxes.some(box => box.checked && !available(box))) {
            show(custom);
            return;
        }

        applying = true;
        try {
            const changed = boxes.filter(box => available(box) && box.checked !== selected.includes(box));
            changed.forEach(box => { box.checked = selected.includes(box); });
            changed.forEach(function (box) {
                // Native radio groups notify listeners only on the newly checked input.
                if (!automatic || box.checked) {
                    box.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
            show(matches(option) ? option : custom);
        } finally {
            applying = false;
        }
    });

    boxes.forEach(function (box) {
        box.addEventListener('change', function (event) {
            if (!applying && event.isTrusted && !matches(select.selectedOptions[0])) {
                show(custom);
            }
        });
    });
});
