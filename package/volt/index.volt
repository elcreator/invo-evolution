{#- Overrides INVO's index.volt: the page INVO rendered goes into the layout the CMS pages use (views/invo-layout.latte). -#}
{{ portal.appPage(content(), dispatcher.getControllerName(), dispatcher.getActionName(), tag.title()) }}
