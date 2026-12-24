{* The customer's Sign.net portal on the service Overview: its address and state, the DNS records
   still to create, and what the package includes. Variables come from ClientAreaView, and $signnet.text
   holds the texts of texts.php. *}
<div class="signnet-overview">
    <h3>{$signnet.portalName|escape}</h3>

    {if $signnet.loadFailed}
        <div class="alert alert-warning">{$signnet.text.overview_load_failed|escape}</div>
    {/if}

    <p>
        {$signnet.text.overview_status|escape}
        {if $signnet.state eq 'active'}
            <span class="label label-success badge badge-success">{$signnet.stateLabel|escape}</span>
        {elseif $signnet.state eq 'suspended'}
            <span class="label label-danger badge badge-danger">{$signnet.stateLabel|escape}</span>
        {elseif $signnet.state eq 'deleted' or $signnet.state eq 'no_portal'}
            <span class="label label-default badge badge-secondary">{$signnet.stateLabel|escape}</span>
        {else}
            <span class="label label-warning badge badge-warning">{$signnet.stateLabel|escape}</span>
        {/if}
    </p>

    {if $signnet.state eq 'setting_up'}
        <p>{$signnet.text.overview_setting_up|escape}</p>
    {elseif $signnet.state eq 'no_portal'}
        <p>{$signnet.text.overview_no_portal|escape}</p>
    {elseif $signnet.state eq 'suspended'}
        <p>{$signnet.text.overview_suspended|escape}</p>
    {elseif $signnet.state eq 'deleted'}
        <p>{$signnet.text.overview_deleted|escape}</p>
    {/if}

    {if $signnet.hostname}
        <p>
            {$signnet.text.overview_address|escape}
            {if $signnet.showLinks}
                <a href="{$signnet.portalUrl|escape}" target="_blank" rel="noopener noreferrer">{$signnet.hostname|escape}</a>
            {else}
                {$signnet.hostname|escape}
            {/if}
        </p>
    {/if}

    {if $signnet.showLinks}
        <p>
            <a class="btn btn-primary" href="{$signnet.portalUrl|escape}" target="_blank" rel="noopener noreferrer">{$signnet.text.overview_open|escape}</a>
            <a class="btn btn-default" href="{$signnet.organisationUrl|escape}" target="_blank" rel="noopener noreferrer">{$signnet.text.overview_organisation|escape}</a>
        </p>
        <p class="text-muted">{$signnet.text.overview_organisation_help|escape}</p>
    {/if}

    {if $signnet.pages}
        <h4>{$signnet.text.overview_manage|escape}</h4>
        <p>
            {if !empty($signnet.pages.people)}<a class="btn btn-default" href="{$signnet.pages.people|escape}">{$signnet.text.overview_people|escape}</a>{/if}
            {if !empty($signnet.pages.branding)}<a class="btn btn-default" href="{$signnet.pages.branding|escape}">{$signnet.text.overview_branding|escape}</a>{/if}
        </p>
    {/if}

    {if $signnet.canCheckAgain}
        {if $signnet.isDnsUnconfirmed}
            <h4>{$signnet.text.dns_unconfirmed_title|escape}</h4>
            <p>{$signnet.text.dns_unconfirmed|escape}
                {if $signnet.dnsRecords}{$signnet.text.dns_still_in_place|escape}{/if}</p>
        {else}
            <h4>{$signnet.text.dns_title|escape}</h4>
            <p>{if $signnet.dnsRecords}{$signnet.text.dns_create|escape}{else}{$signnet.text.dns_none|escape}{/if}</p>
        {/if}
        {if $signnet.dnsRecords}
            <div class="table-responsive"><table class="table table-striped">
                <thead>
                    <tr>
                        <th>{$signnet.text.dns_type|escape}</th>
                        <th>{$signnet.text.dns_name|escape}</th>
                        <th>{$signnet.text.dns_value|escape}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    {foreach $signnet.dnsRecords as $record}
                        <tr>
                            <td>{$record.type|escape}</td>
                            <td><code dir="ltr">{$record.name|escape}</code></td>
                            <td><code dir="ltr">{$record.value|escape}</code></td>
                            <td>
                                <button type="button" class="btn btn-default btn-sm signnet-copy" data-copy="{$record.value|escape}" data-copied="{$signnet.text.dns_copied|escape}">{$signnet.text.dns_copy|escape}</button>
                            </td>
                        </tr>
                    {/foreach}
                </tbody>
            </table></div>
        {/if}
        <form method="post" action="{$signnet.checkAgainUrl|escape}" style="margin-bottom:1em">
            <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
            <button type="submit" class="btn btn-default">{$signnet.text.dns_check_again|escape}</button>
        </form>
    {/if}

    {if $signnet.packageName}
        <h4>{$signnet.packageTitle|escape}</h4>
        {if $signnet.usage}
            <ul class="list-unstyled">
                {foreach $signnet.usage.items as $item}
                    <li>
                        {$item.text|escape}
                        {if $item.past}
                            <span class="label label-danger badge badge-danger">{$item.past|escape}</span>
                        {elseif $item.isRunningLow}
                            <span class="label label-warning badge badge-warning">{$signnet.text.usage_low|escape}</span>
                        {/if}
                        {if $item.covered}
                            <progress aria-label="{$item.item|escape}" max="{$item.covered|escape}" value="{$item.used|escape}" style="display:block;width:100%"></progress>
                        {/if}
                    </li>
                {/foreach}
            </ul>
            {if $signnet.usage.isRunningLow}
                <p>
                    {$signnet.text.usage_need_more|escape}
                    {if !empty($packagesupgrade)}
                        <a href="{$signnet.upgradeUrl|escape}">{$signnet.text.usage_change_package|escape}</a>
                        {if $signnet.usage.hasCarried}<br>{$signnet.text.usage_carried_ends|escape}{/if}
                    {else}
                        {$signnet.text.usage_contact|escape}
                    {/if}
                </p>
            {/if}
            <p class="text-muted">{$signnet.usage.counted|escape} {$signnet.text.usage_updated|escape}</p>
        {elseif $signnet.allocated}
            <ul>
                {foreach $signnet.allocated as $item}
                    <li>{$item.text|escape}</li>
                {/foreach}
            </ul>
        {/if}
        {if $signnet.addons}
            <p>{$signnet.text.package_addons|escape}</p>
            <ul>
                {foreach $signnet.addons as $addon}
                    <li><bdi>{$addon.name|escape}</bdi> &times; {$addon.quantity|escape}</li>
                {/foreach}
            </ul>
        {/if}
    {/if}
</div>
{literal}
<script>
document.querySelectorAll('.signnet-copy').forEach(function (button) {
    button.addEventListener('click', function () {
        navigator.clipboard.writeText(button.getAttribute('data-copy')).then(function () {
            button.textContent = button.getAttribute('data-copied');
        });
    });
});
</script>
{/literal}
