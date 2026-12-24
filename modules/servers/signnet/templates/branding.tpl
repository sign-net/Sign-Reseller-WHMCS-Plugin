{* The colours and logos of a customer's portal, shown in place of the service's Overview. Variables come from
   Customer\CustomerArea and Customer\BrandingPage, and $signnet.text holds the texts of texts.php. Sign.net does not
   show its logos to a browser that says another site's page asked for them, so theirs says nothing. *}
<div class="signnet-page">
    <p><a href="{$signnet.overviewUrl|escape}">&laquo; {$signnet.text.page_back|escape}</a></p>
    <h3>{$signnet.title|escape}</h3>

    {foreach $signnet.notices as $notice}
        <div class="alert alert-{$notice.level|escape}" role="alert">
            {foreach $notice.lines as $line}
                <div>{$line|escape}</div>
            {/foreach}
        </div>
    {/foreach}

    {if $signnet.branding}
        <h4>{$signnet.text.branding_logos|escape}</h4>
        <form method="post" action="{$signnet.pageUrl|escape}" enctype="multipart/form-data">
            <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
            <input type="hidden" name="do" value="logos">
            <div class="form-group">
                <label for="signnetLogo">{$signnet.text.branding_header_logo|escape}</label>
                <p><img src="{$signnet.branding.logoUrl|escape}" alt="{$signnet.text.branding_header_logo_now|escape}" referrerpolicy="no-referrer" style="max-width:270px;max-height:90px;padding:8px;background:{$signnet.branding.topBar|escape}"></p>
                <input type="file" id="signnetLogo" name="logo" accept="image/png,image/jpeg,image/gif,image/svg+xml">
                <p class="text-muted">{$signnet.text.branding_header_logo_help|escape}</p>
            </div>
            <div class="form-group">
                <label for="signnetSignInLogo">{$signnet.text.branding_sign_in_logo|escape}</label>
                <p><img src="{$signnet.branding.signInLogoUrl|escape}" alt="{$signnet.text.branding_sign_in_logo_now|escape}" referrerpolicy="no-referrer" style="max-width:270px;max-height:270px"></p>
                <input type="file" id="signnetSignInLogo" name="sign_in_logo" accept="image/png,image/jpeg,image/gif,image/svg+xml">
                <p class="text-muted">{$signnet.text.branding_sign_in_logo_help|escape}</p>
            </div>
            <p class="text-muted">{$signnet.text.branding_files|escape}</p>
            <button type="submit" class="btn btn-primary">{$signnet.text.branding_upload|escape}</button>
        </form>

        <hr>
        <h4>{$signnet.text.branding_colours|escape}</h4>
        <form method="post" action="{$signnet.pageUrl|escape}">
            <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
            <input type="hidden" name="do" value="colors">
            {foreach $signnet.branding.colors as $color}
                <div class="form-group">
                    <label for="signnet-{$color.name|escape}" id="signnet-{$color.name|escape}-label">{$color.label|escape}</label>
                    <div style="display:flex;gap:8px;align-items:center">
                        <input type="color" class="signnet-picker" data-for="signnet-{$color.name|escape}" aria-labelledby="signnet-{$color.name|escape}-label">
                        <input type="text" dir="ltr" class="form-control" style="max-width:140px" id="signnet-{$color.name|escape}"
                            name="colors[{$color.name|escape}]" value="{$color.value|escape}" maxlength="7"
                            pattern="{$signnet.branding.colorPattern|escape}" title="{$signnet.text.colour_format|escape}"{if $color.isRequired} required{/if}>
                    </div>
                    <input type="hidden" name="shown[{$color.name|escape}]" value="{$color.value|escape}">
                    <p class="text-muted">{$color.hint|escape}</p>
                </div>
            {/foreach}
            <button type="submit" class="btn btn-primary">{$signnet.text.branding_save_colours|escape}</button>
        </form>
    {/if}
</div>
{literal}
<script>
document.querySelectorAll('.signnet-page form').forEach(function (form) {
    form.addEventListener('submit', function () {
        form.querySelectorAll('button[type="submit"]').forEach(function (button) {
            button.disabled = true;
        });
    });
});
// The Back button may bring the page back as it was left.
window.addEventListener('pageshow', function () {
    document.querySelectorAll('.signnet-page button[type="submit"]').forEach(function (button) {
        button.disabled = false;
    });
});
document.querySelectorAll('.signnet-picker').forEach(function (picker) {
    var field = document.getElementById(picker.getAttribute('data-for'));
    function show() {
        var hex = field.value.trim();
        if (/^#[0-9a-f]{3}$/i.test(hex)) {
            hex = '#' + hex[1] + hex[1] + hex[2] + hex[2] + hex[3] + hex[3];
        }
        if (/^#[0-9a-f]{6}$/i.test(hex)) {
            picker.value = hex;
        }
        // A picker always shows some colour, so it is dimmed when there is none.
        picker.style.opacity = hex === '' ? 0.3 : 1;
    }
    picker.addEventListener('input', function () {
        field.value = picker.value;
        show();
    });
    field.addEventListener('input', show);
    show();
});
</script>
{/literal}
