{% extends 'base.html.twig' %}

{% block title %}Log in failed{% endblock %}

{% block body %}
    {% if error %}
        <div class="alert alert-danger">{{ error.messageKey|trans(error.messageData, 'security') }}</div>
    {% endif %}

    <h1 class="h3 mb-3 font-weight-normal">The provider did not log you in</h1>

    <a href="{{ path('_oidc_login_start_<?= $firewall_name ?>') }}" class="btn btn-lg btn-primary">Try again</a>
{% endblock %}
