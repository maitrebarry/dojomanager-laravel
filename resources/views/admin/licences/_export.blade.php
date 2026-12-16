{{-- Pages de cartes exposées à l'atelier (génération du PDF page par page, avec progression).
     Chaque page (.print-page / .mockup-page) porte data-title et data-names. --}}
<script src="https://cdn.jsdelivr.net/npm/html-to-image@1.11.11/dist/html-to-image.js"></script>
<script>
    window.DojoCards = {
        list: function () {
            return Array.prototype.slice.call(document.querySelectorAll('[data-card-page]'));
        },
        pages: function () {
            return this.list().map(function (p) { return { title: p.dataset.title || '', names: p.dataset.names || '' }; });
        },
        // Image d'une page, à poser sur une feuille A4 avec une marge de 8 mm (comme à l'impression).
        capture: function (index) {
            var page = this.list()[index];
            return window.htmlToImage.toJpeg(page, { pixelRatio: 3, quality: 0.95, backgroundColor: '#ffffff', style: { margin: '0' } })
                .then(function (img) { return { img: img, width: page.offsetWidth, height: page.offsetHeight }; });
        },
    };
</script>
