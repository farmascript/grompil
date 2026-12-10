(() => {
    'use strict';

    const seenIds = new Set();
    const processedFields = new WeakSet();
    const fieldSelector = 'input[id^="field-"], select[id^="field-"], textarea[id^="field-"]';
    document.querySelectorAll('[id]:not([id^="field-"])').forEach((element) => seenIds.add(element.id));

    const makeIdsUnique = (root) => {
        const fields = [];
        if (root instanceof Element && root.matches(fieldSelector)) fields.push(root);
        if (root.querySelectorAll) fields.push(...root.querySelectorAll(fieldSelector));

        fields.forEach((field) => {
            if (processedFields.has(field)) return;
            processedFields.add(field);
            const baseId = field.id;
            let candidateId = baseId;
            let suffix = 2;
            while (seenIds.has(candidateId)) {
                candidateId = `${baseId}-${suffix}`;
                suffix += 1;
            }
            if (candidateId !== field.id) field.id = candidateId;
            seenIds.add(candidateId);
        });
    };

    makeIdsUnique(document);

    new MutationObserver((records) => {
        records.forEach((record) => {
            record.addedNodes.forEach((node) => {
                if (node instanceof Element) makeIdsUnique(node);
            });
        });
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
