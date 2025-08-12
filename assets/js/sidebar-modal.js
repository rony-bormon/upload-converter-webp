jQuery(function ($) {
  $(document).on("click", "#wpturbo-convert-sidebar", function () {
    var btn = $(this);
    var id = btn.data("id");
    var msg = $("#wpturbo-convert-msg");
    msg.text("Converting...");

    $.post(
      wpturbo_vars.ajaxurl,
      {
        action: "wpturbo_convert_single",
        id: id,
        nonce: wpturbo_vars.nonce,
      },
      function (res) {
        if (res.success) {
          msg.html('<span style="color:green;">✔ ' + res.data + "</span>");
        } else {
          msg.html('<span style="color:red;">✖ ' + res.data + "</span>");
        }
      }
    ).fail(function () {
      msg.html('<span style="color:red;">✖ AJAX error</span>');
    });
  });
});
