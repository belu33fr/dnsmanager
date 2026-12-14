/**
 * Onglet « Facturation » d'un domaine : zone « Année à ajouter » (1 par défaut) et bouton « Ajout validité »,
 * placés à côté de « Date de renouvellement ». Un clic avance cette date du nombre d'années saisi, côté serveur
 * (ajax/renewal.php), puis met à jour le champ affiché.
 *
 * L'onglet est fourni par le plugin Champs supplémentaires et chargé après la page : on guette son apparition.
 */
(function () {
    'use strict';

    var FIELD = 'datederenouvellementfield';
    var fr    = String(document.documentElement.lang || 'fr').toLowerCase().indexOf('fr') === 0;
    var TXT   = fr
        ? { label: 'Année à ajouter', button: 'Ajout validité', running: 'Ajout en cours…',
            done: 'Date de renouvellement portée au %s.', doneExp: "Date d'expiration portée au %s.", fail: 'Échec : ', comm: 'Erreur de communication avec le serveur.' }
        : { label: 'Years to add', button: 'Add validity', running: 'Adding…',
            done: 'Renewal date moved to %s.', doneExp: 'Expiration date moved to %s.', fail: 'Failed: ', comm: 'Communication error with the server.' };

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function domainId() {
        var m = String(location.search).match(/[?&]id=(\d+)/);
        return m ? parseInt(m[1], 10) : 0;
    }

    function csrfToken() {
        var el = document.querySelector('meta[property="glpi:csrf_token"]');
        return el ? el.content : '';
    }

    /**
     * Le sélecteur de date de GLPI (flatpickr) est attaché à l'élément qui ENTOURE le champ, pas au champ
     * lui-même : on le cherche en remontant. Modifier seulement la valeur du champ ne met pas à jour l'affichage.
     */
    function findPicker(input) {
        var el = input;
        while (el && el !== document.body) {
            if (el._flatpickr) return el._flatpickr;
            el = el.parentElement;
        }
        return null;
    }

    /** Affiche la nouvelle date dans le champ ; renvoie false si on n'a pas pu garantir l'affichage */
    function showDate(input, date) {
        var fp = findPicker(input);
        if (fp && typeof fp.setDate === 'function') {
            fp.setDate(date, true);
            return true;
        }
        input.value = date;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        return false;
    }

    function inject() {
        var input = document.querySelector('input[name="' + FIELD + '"]');
        if (!input || input.dataset.dnsRenewal === '1') return;
        var id = domainId();
        // Pas de widget pour un champ en lecture seule ou hors d'une fiche de domaine
        if (!id || input.disabled || input.readOnly) return;
        input.dataset.dnsRenewal = '1';

        var host = input.closest('.form-field') || input.parentNode;
        var box  = document.createElement('div');
        box.className = 'form-field row col-12 col-sm-6 mb-2';
        box.innerHTML =
            '<label class="col-form-label col-xxl-5 text-xxl-end" for="dns-renew-years">' + esc(TXT.label) + '</label>' +
            '<div class="col-xxl-7 d-flex align-items-center gap-2 flex-wrap">' +
                '<input type="number" id="dns-renew-years" class="form-control" min="1" max="20" step="1" value="1" style="max-width:90px">' +
                '<button type="button" id="dns-renew-btn" class="btn btn-outline-primary">' +
                    '<i class="ti ti-calendar-plus me-1"></i>' + esc(TXT.button) + '</button>' +
            '</div>' +
            '<div id="dns-renew-msg" class="col-12 mt-2"></div>';
        host.insertAdjacentElement('afterend', box);

        var btn   = box.querySelector('#dns-renew-btn');
        var yearsEl = box.querySelector('#dns-renew-years');
        var msg   = box.querySelector('#dns-renew-msg');

        btn.addEventListener('click', function () {
            var years = parseInt(yearsEl.value, 10);
            if (!years || years < 1) years = 1;
            btn.disabled = true;
            msg.innerHTML = '<div class="text-muted">' + esc(TXT.running) + '</div>';

            fetch((window.CFG_GLPI ? CFG_GLPI.root_doc : '') + '/plugins/dnsmanager/ajax/renewal.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Glpi-Csrf-Token': csrfToken()
                },
                body: 'domain_id=' + id + '&years=' + years
            })
            .then(function (r) { return r.text(); })
            .then(function (text) {
                var d;
                try { d = JSON.parse(text); } catch (e) { throw new Error(TXT.comm); }
                btn.disabled = false;
                if (d.success) {
                    var shown = showDate(input, d.date);
                    var text  = TXT.done.replace('%s', d.date)
                        + (d.expiration ? ' ' + TXT.doneExp.replace('%s', d.expiration) : '');
                    msg.innerHTML = '<div class="alert alert-success mb-0 py-1"><i class="ti ti-circle-check me-1"></i>'
                        + esc(text) + '</div>';
                    // Sélecteur de date introuvable : on recharge l'onglet (la date est déjà enregistrée)
                    if (!shown && typeof window.reloadTab === 'function') {
                        setTimeout(function () { window.reloadTab(''); }, 700);
                    }
                } else {
                    msg.innerHTML = '<div class="alert alert-danger mb-0 py-1">' + esc(TXT.fail + (d.message || '')) + '</div>';
                }
            })
            .catch(function (e) {
                btn.disabled = false;
                msg.innerHTML = '<div class="alert alert-danger mb-0 py-1">' + esc(e.message || TXT.comm) + '</div>';
            });
        });
    }

    var timer = null;
    function schedule() {
        if (timer) return;
        timer = setTimeout(function () { timer = null; inject(); }, 80);
    }
    function start() {
        if (window.MutationObserver && document.body) {
            new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
        }
        schedule();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
