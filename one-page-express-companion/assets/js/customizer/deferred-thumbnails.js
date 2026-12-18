/*
 * The section and header preset thumbnails are hosted on onepageexpress.com. They are printed with data-ope-src
 * instead of src, so opening the Customizer does not load them; they are loaded when the list that shows them is
 * opened: a Customizer section being expanded, or the companion's right sidebar ( "Add sections into page" ).
 */
(function ($, api) {
    var ATTR = 'data-ope-src';

    function loadImages($root) {
        $root.find('img[' + ATTR + ']').each(function () {
            this.setAttribute('src', this.getAttribute(ATTR));
            this.removeAttribute(ATTR);
        });
    }

    function loadSection(sectionId) {
        api.control.each(function (control) {
            if (control.container && control.section() === sectionId) {
                loadImages(control.container);
            }
        });
    }

    function watchSection(section) {
        section.expanded.bind(function (expanded) {
            if (expanded) {
                loadSection(section.id);
            }
        });

        if (section.expanded()) {
            loadSection(section.id);
        }
    }

    if (window.hooksManager) {
        window.hooksManager.addAction('right_sidebar_opened', function (elementId, options, $container) {
            loadSection(elementId);

            if ($container) {
                loadImages($container);
            }
        });
    }

    api.bind('ready', function () {
        api.section.each(watchSection);
        api.section.bind('add', watchSection);
    });
})(jQuery, wp.customize);
