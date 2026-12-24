{* The customer's Sign.net portal on the service Overview: its address and state, the DNS records
   still to create, and what the package includes. Variables come from ClientAreaView. *}
<div class="signnet-overview">
    <h3>{$signnet.portalName|escape}</h3>

    {if $signnet.loadFailed}
        <div class="alert alert-warning">We could not load your portal's details right now. Please try again later.</div>
    {/if}

    <p>
        Status:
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
        <p>Your portal is being set up. We will email you when it is ready.</p>
    {elseif $signnet.state eq 'no_portal'}
        <p>This service has no portal. If you expected one, please contact us.</p>
    {elseif $signnet.state eq 'suspended'}
        <p>Your portal is suspended, so nobody can sign in to it. Please contact us.</p>
    {elseif $signnet.state eq 'deleted'}
        <p>This portal has been deleted.</p>
    {/if}

    {if $signnet.hostname}
        <p>
            Address:
            {if $signnet.showLinks}
                <a href="{$signnet.portalUrl|escape}" target="_blank" rel="noopener noreferrer">{$signnet.hostname|escape}</a>
            {else}
                {$signnet.hostname|escape}
            {/if}
        </p>
    {/if}

    {if $signnet.showLinks}
        <p>
            <a class="btn btn-primary" href="{$signnet.portalUrl|escape}" target="_blank" rel="noopener noreferrer">Open portal</a>
            <a class="btn btn-default" href="{$signnet.organisationUrl|escape}" target="_blank" rel="noopener noreferrer">Colours, logos and people</a>
        </p>
        <p class="text-muted">Once signed in, the portal's administrators can change its colours and logos, and invite
            and remove people, on its Organisation page.</p>
    {/if}

    {if $signnet.pages}
        <h4>Manage your portal here</h4>
        <p>
            {if !empty($signnet.pages.people)}<a class="btn btn-default" href="{$signnet.pages.people|escape}">People</a>{/if}
            {if !empty($signnet.pages.branding)}<a class="btn btn-default" href="{$signnet.pages.branding|escape}">Colours and logos</a>{/if}
        </p>
    {/if}

    {if $signnet.canCheckAgain}
        {if $signnet.isDnsUnconfirmed}
            <h4>Your portal's DNS records</h4>
            <p>We could not confirm your portal's DNS records just now.
                {if $signnet.dnsRecords}If your portal does not open, check that these records are still in place.{/if}</p>
        {else}
            <h4>Point your domain at your portal</h4>
            {if $signnet.dnsRecords}
                <p>Create these records with your DNS provider. Changes can take a few hours to spread.</p>
            {else}
                <p>Your portal's address is not connected yet, so there are no DNS records to create. Click Check again
                    to connect it.</p>
            {/if}
        {/if}
        {if $signnet.dnsRecords}
            <div class="table-responsive"><table class="table table-striped">
                <thead>
                    <tr><th>Type</th><th>Name</th><th>Value</th><th></th></tr>
                </thead>
                <tbody>
                    {foreach $signnet.dnsRecords as $record}
                        <tr>
                            <td>{$record.type|escape}</td>
                            <td><code>{$record.name|escape}</code></td>
                            <td><code>{$record.value|escape}</code></td>
                            <td>
                                <button type="button" class="btn btn-default btn-sm signnet-copy" data-copy="{$record.value|escape}">Copy</button>
                            </td>
                        </tr>
                    {/foreach}
                </tbody>
            </table></div>
        {/if}
        <form method="post" action="{$signnet.checkAgainUrl|escape}" style="margin-bottom:1em">
            <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
            <button type="submit" class="btn btn-default">Check again</button>
        </form>
    {/if}

    {if $signnet.packageName}
        <h4>Your package: {$signnet.packageName|escape}</h4>
        {if $signnet.usage}
            <ul class="list-unstyled">
                {foreach $signnet.usage.items as $item}
                    <li>
                        {if $item.covered}
                            {$item.item|escape}: {$item.used|escape} of {$item.covered|escape} used{if $item.carried}
                                ({$item.carried|escape} of the {$item.covered|escape} carried over){/if}
                            {if $item.past}
                                <span class="label label-danger badge badge-danger">{$item.past|escape} over</span>
                            {elseif $item.isRunningLow}
                                <span class="label label-warning badge badge-warning">Running low</span>
                            {/if}
                            <progress aria-label="{$item.item|escape}" max="{$item.covered|escape}" value="{$item.used|escape}" style="display:block;width:100%"></progress>
                        {else}
                            {$item.item|escape}: {$item.used|escape} used; your package includes none
                        {/if}
                    </li>
                {/foreach}
            </ul>
            {if $signnet.usage.isRunningLow}
                <p>
                    Need more?
                    {if !empty($packagesupgrade)}<a href="{$signnet.upgradeUrl|escape}">Change your package</a>{if $signnet.usage.hasCarried}.
                        A new package does not keep what was carried over.{/if}{else}Please contact us.{/if}
                </p>
            {/if}
            <p class="text-muted">Documents and notarisations are counted from {$signnet.usage.countedFrom|escape}{if $signnet.usage.startsAgain}
                and start again on {$signnet.usage.startsAgain|escape}{/if}. These figures are updated about once an hour.</p>
        {elseif $signnet.allocated}
            <ul>
                {foreach $signnet.allocated as $item}
                    <li>{$item.item|escape}: {$item.quantity|escape}</li>
                {/foreach}
            </ul>
        {/if}
        {if $signnet.addons}
            <p>Add-ons:</p>
            <ul>
                {foreach $signnet.addons as $addon}
                    <li>{$addon.name|escape} &times; {$addon.quantity|escape}</li>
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
            button.textContent = 'Copied';
        });
    });
});
</script>
{/literal}
