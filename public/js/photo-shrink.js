/*
 * Photos plus légères à l'envoi. Une photo prise à la tablette ou au téléphone pèse
 * souvent 3 à 8 Mo : l'envoyer telle quelle rend l'enregistrement très lent, surtout
 * sur une connexion mobile. Avant l'envoi, chaque photo JPEG choisie dans un champ
 * fichier d'image est réduite à 1280 px au plus (largement assez pour une carte de
 * licence). Le navigateur redresse aussi la photo d'après son orientation EXIF.
 *
 * Les PNG (signatures, cachets) ne sont pas touchés : ils gardent leur transparence.
 * Un champ marqué data-no-shrink est laissé tel quel. Si le formulaire est envoyé
 * pendant la réduction, l'envoi attend la fin de la réduction.
 */
(function () {
    var MAX = 1280, QUALITY = 0.85, MIN_SIZE = 600 * 1024;

    function shrink(file, done) {
        if (!/^image\/jpe?g$/i.test(file.type) || file.size < MIN_SIZE) { done(file); return; }
        var url = URL.createObjectURL(file), img = new Image();
        img.onload = function () {
            URL.revokeObjectURL(url);
            var r = Math.min(1, MAX / Math.max(img.naturalWidth, img.naturalHeight));
            var c = document.createElement('canvas');
            c.width = Math.round(img.naturalWidth * r);
            c.height = Math.round(img.naturalHeight * r);
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            c.toBlob(function (blob) {
                if (!blob || blob.size >= file.size) { done(file); return; }
                var name = (file.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg';
                done(new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() }));
            }, 'image/jpeg', QUALITY);
        };
        img.onerror = function () { URL.revokeObjectURL(url); done(file); };
        img.src = url;
    }
    window.dojoShrinkImage = shrink;

    function eligible(input) {
        return input && input.type === 'file' && input.name && !input.hasAttribute('data-no-shrink')
            && /image/.test(input.getAttribute('accept') || '') && typeof DataTransfer !== 'undefined';
    }

    document.addEventListener('change', function (e) {
        var input = e.target;
        if (!eligible(input) || !input.files || !input.files.length) return;
        var form = input.form, files = Array.prototype.slice.call(input.files), out = [], left = files.length;
        if (form) form._dojoShrinking = (form._dojoShrinking || 0) + 1;
        files.forEach(function (f, i) {
            shrink(f, function (small) {
                out[i] = small;
                if (--left) return;
                try {
                    var dt = new DataTransfer();
                    out.forEach(function (x) { dt.items.add(x); });
                    input.files = dt.files; // sans nouvel événement « change »
                } catch (err) { /* navigateur ancien : la photo d'origine est envoyée */ }
                if (!form) return;
                form._dojoShrinking--;
                if (!form._dojoShrinking && form._dojoWaiting) {
                    var submitter = form._dojoWaiting; form._dojoWaiting = null;
                    if (form.requestSubmit) form.requestSubmit(submitter instanceof HTMLElement ? submitter : undefined);
                    else form.submit();
                }
            });
        });
    }, true);

    // Envoi demandé pendant la réduction : il attend la photo réduite.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form && form._dojoShrinking > 0) {
            e.preventDefault();
            e.stopImmediatePropagation();
            form._dojoWaiting = e.submitter || true;
        }
    }, true);
})();
