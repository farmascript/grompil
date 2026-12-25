(() => {
    'use strict';

    function directChildText(parent, name) {
        const child = Array.from(parent?.children || []).find((node) => node.localName === name);
        return child?.textContent?.trim() || '';
    }

    function parse(xmlText) {
        const source = String(xmlText || '');
        const document = new DOMParser().parseFromString(source, 'application/xml');
        if (document.querySelector('parsererror')) throw new Error('invalid_xml');
        const root = document.documentElement;
        if (root?.localName !== 'eid') throw new Error('invalid_eid_export');
        const identity = Array.from(root.children).find((node) => node.localName === 'identity');
        const card = Array.from(root.children).find((node) => node.localName === 'card');
        const address = Array.from(root.children).find((node) => node.localName === 'address');
        if (!identity) throw new Error('missing_identity');

        const nationalNumber = identity.getAttribute('nationalnumber') || '';
        if (nationalNumber && !/^\d{11}$/.test(nationalNumber)) throw new Error('invalid_national_number');
        const dateDigits = identity.getAttribute('dateofbirth') || '';
        const dateOfBirth = /^\d{8}$/.test(dateDigits)
            ? `${dateDigits.slice(0, 4)}-${dateDigits.slice(4, 6)}-${dateDigits.slice(6, 8)}`
            : '';
        const expiryDigits = card?.getAttribute('validitydateend') || '';
        const eidValidUntil = /^\d{8}$/.test(expiryDigits)
            ? `${expiryDigits.slice(0, 4)}-${expiryDigits.slice(4, 6)}-${expiryDigits.slice(6, 8)}`
            : '';
        const fullStreet = directChildText(address, 'streetandnumber');
        let street = fullStreet;
        let houseNumber = '';
        let boxNumber = '';
        const addressMatch = /^(.*?)\s+(\d+[A-Za-z]?)(?:\s*(?:\/|\b(?:bus|bo[iî]te)\b)\s*([A-Za-z0-9-]+))?\s*$/iu.exec(fullStreet);
        if (addressMatch) {
            street = addressMatch[1].trim();
            houseNumber = addressMatch[2].trim();
            boxNumber = (addressMatch[3] || '').trim();
        }

        return {
            firstNames: [directChildText(identity, 'firstname'), directChildText(identity, 'middlenames')]
                .filter(Boolean).join(' '),
            lastName: directChildText(identity, 'name'),
            nationalNumber,
            dateOfBirth,
            eidValidUntil,
            gender: identity.getAttribute('gender') || '',
            nationality: directChildText(identity, 'nationality'),
            placeOfBirth: directChildText(identity, 'placeofbirth'),
            street,
            houseNumber,
            boxNumber,
            postalCode: directChildText(address, 'zip'),
            city: directChildText(address, 'municipality'),
        };
    }

    window.GrompilEidViewerData = Object.freeze({ parse });
})();
