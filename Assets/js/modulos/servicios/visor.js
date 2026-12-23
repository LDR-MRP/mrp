const SrvVisor = {
    isImage(file) {
        return String(file.mime ?? '').toLowerCase().startsWith('image/');
    },

    link(file, group, urlFor, label) {
        const $link = $('<a>').attr('href', urlFor(file)).text(label);
        if (!this.isImage(file)) {
            return $link.attr('target', '_blank').attr('rel', 'noopener noreferrer');
        }
        return $link.on('click', event => {
            event.preventDefault();
            this.open(file, group, urlFor, event.currentTarget);
        });
    },

    open(file, group, urlFor, opener) {
        const images = group.filter(image => this.isImage(image));
        const index = images.indexOf(file);
        if (index === -1) return;
        this.ensureModal();
        this.images = images;
        this.index = index;
        this.urlFor = urlFor;
        this.opener = opener;
        this.render();
        this.modal.show();
    },

    ensureModal() {
        if (this.modal) return;
        const $modal = $('<div>', {class: 'modal fade', tabindex: -1, 'aria-labelledby': 'srv-visor-titulo', 'aria-hidden': 'true'});
        this.$title = $('<h5>', {id: 'srv-visor-titulo', class: 'modal-title text-break'});
        this.$meta = $('<p>', {class: 'srv-tenue mb-2'});
        this.$status = $('<p>', {class: 'srv-carga text-center', role: 'status'});
        this.$canvas = $('<div>', {class: 'srv-visor-imagen'});
        this.$position = $('<span>', {class: 'srv-tenue', 'aria-live': 'polite'});
        this.$previous = $('<button>', {type: 'button', class: 'btn srv-btn'}).text('Anterior').on('click', () => this.move(-1));
        this.$next = $('<button>', {type: 'button', class: 'btn srv-btn'}).text('Siguiente').on('click', () => this.move(1));
        this.$download = $('<a>', {class: 'btn srv-btn srv-btn-primario'}).text('Descargar');
        $modal.append($('<div>', {class: 'modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable'}).append(
            $('<div>', {class: 'modal-content'}).append(
                $('<div>', {class: 'modal-header'}).append(this.$title,
                    $('<button>', {type: 'button', class: 'btn-close', 'data-bs-dismiss': 'modal', 'aria-label': 'Cerrar'})),
                $('<div>', {class: 'modal-body'}).append(this.$meta, this.$status, this.$canvas),
                $('<div>', {class: 'modal-footer'}).append(this.$previous, this.$position, this.$next, this.$download,
                    $('<button>', {type: 'button', class: 'btn srv-btn', 'data-bs-dismiss': 'modal'}).text('Cerrar'))
            )
        ));
        $('.srv-modulo').first().append($modal);
        $modal.on('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopImmediatePropagation();
                this.modal.hide();
            } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                this.move(event.key === 'ArrowLeft' ? -1 : 1);
            }
        });
        $modal.on('hidden.bs.modal', () => {
            this.$image = null;
            this.$canvas.empty();
            this.images = [];
            this.opener?.focus();
            this.opener = null;
        });
        this.modal = bootstrap.Modal.getOrCreateInstance($modal[0]);
    },

    move(step) {
        const next = this.index + step;
        if (next < 0 || next >= this.images.length) return;
        this.index = next;
        this.render();
    },

    render() {
        const file = this.images[this.index];
        const name = file.nombre_original || 'Evidencia';
        const url = this.urlFor(file);
        this.$title.text(name);
        this.$meta.text([file.created_at ? SrvFechas.utc(file.created_at) : '', file.usuario].filter(Boolean).join(' · '));
        this.$download.attr('href', url).attr('download', name);
        const multiple = this.images.length > 1;
        this.$previous.toggleClass('d-none', !multiple).prop('disabled', this.index === 0);
        this.$next.toggleClass('d-none', !multiple).prop('disabled', this.index === this.images.length - 1);
        this.$position.text(multiple ? `${this.index + 1} / ${this.images.length}` : '');
        this.$status.text('Cargando imagen…');
        const $image = $('<img>', {class: 'd-none', alt: name});
        this.$image = $image;
        $image.on('load', () => {
            if (this.$image !== $image) return;
            $image.removeClass('d-none');
            this.$status.text('');
        }).on('error', () => {
            if (this.$image !== $image) return;
            $image.addClass('d-none');
            this.$status.text('No se pudo cargar la imagen.');
        });
        this.$canvas.empty().append($image);
        $image.attr('src', url);
    }
};
