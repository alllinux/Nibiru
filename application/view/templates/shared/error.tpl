<!DOCTYPE html>
<html class="no-js" lang="de">
<head>
    <title>{$errorTitle|default:'Seite nicht gefunden'} | [APP NAME]</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="robots" content="{$metaRobots|default:'noindex, follow'}">
    <meta name="description" content="{$errorMessage|default:'Die angeforderte Seite konnte leider nicht gefunden werden.'}">
    {foreach item=style from=$css}
        <link href="{$style.path}"{foreach from=$style.css key=k item=v} {$k}="{$v}"{/foreach}>
    {/foreach}
    {* [PLEASE SPECIFY] your favicon: *}
    <link rel="shortcut icon" href="/public/images/favicon.png" sizes="72x72">
</head>
<body>

<!-- 404 ERROR PAGE CONTENT START -->
<section style="min-height: 100vh; display: flex; align-items: center; background: #f6f6f6;">
    <div style="max-width: 720px; margin: 0 auto; padding: 40px 20px; text-align: center;">
        <div class="error-page-content">
            <!-- Logo — [PLEASE SPECIFY] your application logo -->
            <div style="margin-bottom: 50px;">
                <a href="{$homeUrl|default:'/'}">
                    <img src="/public/images/logo.svg"
                         alt="[APP NAME]"
                         style="max-width: 250px; height: auto;">
                </a>
            </div>

            <!-- Error Code -->
            <h1 style="font-size: 150px; line-height: 1; margin: 0 0 30px; font-weight: 700; color: #2c3e50;">
                {$errorCode|default:'404'}
            </h1>

            <!-- Error Title -->
            <h2 style="font-size: 28px; margin: 0 0 20px; font-weight: 500; color: #333;">
                {$errorTitle|default:'Seite nicht gefunden'}
            </h2>

            <!-- Error Message -->
            <p style="font-size: 18px; line-height: 1.6; color: #6c757d; margin-bottom: 20px;">
                {$errorMessage|default:'Die angeforderte Seite konnte leider nicht gefunden werden.'}
            </p>

            <!-- Error Suggestion -->
            <p style="font-size: 14px; color: #999; margin-bottom: 30px;">
                {$errorSuggestion|default:'Die Seite wurde möglicherweise verschoben, gelöscht oder existiert nicht mehr.'}
            </p>

            {* Show requested URL for reference *}
            {if $requestedUri}
            <p style="font-size: 12px; color: #aaa; margin-bottom: 40px;">
                <span style="color: #333;">Angeforderte URL:</span>
                <code style="background: #ededed; padding: 2px 8px; border-radius: 3px; font-family: monospace;">{$requestedUri}</code>
            </p>
            {/if}

            <!-- Action Buttons — [PLEASE SPECIFY] the links of your application -->
            <div style="margin-top: 40px;">
                <a href="{$homeUrl|default:'/'}"
                   style="display: inline-block; padding: 12px 30px; background: #333; color: #fff; text-decoration: none; border-radius: 4px; margin: 5px; font-weight: 500;">
                    Zur Startseite
                </a>
                {if $secondaryUrl}
                <a href="{$secondaryUrl}"
                   style="display: inline-block; padding: 12px 30px; background: transparent; color: #333; text-decoration: none; border: 1px solid #333; border-radius: 4px; margin: 5px; font-weight: 500;">
                    {$secondaryLabel|default:'[SECONDARY PAGE]'}
                </a>
                {/if}
                {if $contactUrl}
                <a href="{$contactUrl}"
                   style="display: inline-block; padding: 12px 30px; background: transparent; color: #333; text-decoration: none; border: 1px solid #333; border-radius: 4px; margin: 5px; font-weight: 500;">
                    Kontakt
                </a>
                {/if}
            </div>
        </div>
    </div>
</section>
<!-- 404 ERROR PAGE CONTENT END -->

<!-- Minimal scripts -->
{foreach item=script from=$js}
    <script src="{$script.path}" type="{$script.js.type|default:'text/javascript'}"{if isset($script.js.defer) && $script.js.defer} defer{/if}></script>
{/foreach}
</body>
</html>
