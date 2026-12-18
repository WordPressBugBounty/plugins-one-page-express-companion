(function ($) {
  CP_Customizer.addModule(function () {
    var used = false;
    CP_Customizer.bind(CP_Customizer.events.PREVIEW_LOADED, function () {
      if (used) {
        return;
      }
      used = true;

      var $activatePageCard = $(
        '.reiki-needed-container[data-type="activate"]'
      );
      var $openPageCard = $('.reiki-needed-container[data-type="select"]');
      // Making an inner page editable is not part of this plugin: a theme ( One Page Express PRO ) may add its own
      // card for it ( cloudpress\customizer\global_scripts ). It is shown only when the theme added it.
      var $makeEditable = $(
        '.reiki-needed-container[data-type="edit-this-page"]'
      );

      var data = CP_Customizer.preview.data();
      var toAppend;

      if (data.postType !== "page" || data.isArchive) {
        try {
          if (wp.customize.panel("page_content_panel")) {
            wp.customize.panel("page_content_panel").container.eq(0).remove();
            wp.customize.panel("page_content_panel").deactivate();
            return;
          }
        } catch (e) {
          console.log("error deactivate page_content_panel");
        }
      }

      var canMaintainThis =
        $makeEditable.length > 0 &&
        data.postType === "page" &&
        data.pageID !== false;

      if (data.maintainable) {
      } else {
        if (canMaintainThis) {
          toAppend = $makeEditable.clone().show();
          wp.customize
            .panel("page_content_panel")
            .container.eq(0)
            .find(".sections-list-reorder")
            .empty()
            .append(toAppend);
        } else {
          if (!data.hasFrontPage) {
            toAppend = $activatePageCard.clone().show();
            wp.customize
              .panel("page_content_panel")
              .container.eq(0)
              .find(".sections-list-reorder")
              .empty()
              .append(toAppend);
          } else {
            if (!data.isFrontPage) {
              toAppend = $openPageCard.clone().show();
              wp.customize
                .panel("page_content_panel")
                .container.eq(0)
                .find(".sections-list-reorder")
                .empty()
                .append(toAppend);
            }
          }
        }
      }

      if (toAppend) {
        toAppend.show();
      }
    });
  });
})(jQuery);
