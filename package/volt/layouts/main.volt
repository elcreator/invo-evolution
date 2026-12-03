{#- Overrides INVO's layouts/main.volt: the navigation and the footer moved to views/invo-layout.latte, managed in the CMS. -#}
{% set controller = dispatcher.getControllerName()|lower %}
{% set isApp = session.has('auth') and controller in ['invoices', 'companies', 'products', 'producttypes'] %}
{% if controller == 'session' %}
    {{ content() }}
{% elseif isApp %}
    <div class="container">
        {{ flash.output() }}
        {{ content() }}
    </div>
{% else %}
    <div class="flash-wrap">{{ flash.output() }}</div>
    {{ content() }}
{% endif %}
