{* The people on a customer's portal, shown in place of the service's Overview. Variables come from
   Customer\CustomerArea and Customer\PeoplePage. *}
<div class="signnet-page">
    <p><a href="{$signnet.overviewUrl|escape}">&laquo; Back to the service</a></p>
    <h3>People on {$signnet.portalName|escape}</h3>

    {foreach $signnet.notices as $notice}
        <div class="alert alert-{$notice.level|escape}" role="alert">
            {foreach $notice.lines as $line}
                <div>{$line|escape}</div>
            {/foreach}
        </div>
    {/foreach}

    {if $signnet.toConfirm}
        <h4>{if $signnet.toConfirmCount eq 1}Add this person?{else}Add these {$signnet.toConfirmCount} people?{/if}</h4>
        <p>Whoever is new is sent an email with a link to set a password.</p>
        <table class="table table-striped">
            <thead>
                <tr><th>Name</th><th>Email address</th></tr>
            </thead>
            <tbody>
                {foreach $signnet.toConfirm as $person}
                    <tr>
                        <td>{$person.name|escape}</td>
                        <td>{$person.email|escape}</td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
        <form method="post" action="{$signnet.pageUrl|escape}">
            <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
            <input type="hidden" name="do" value="add_list">
            <input type="hidden" name="list" value="{$signnet.listToConfirm|escape}">
            <button type="submit" class="btn btn-primary">Add</button>
            <a class="btn btn-default" href="{$signnet.pageUrl|escape}">Cancel</a>
        </form>
    {else}
        {if $signnet.people !== null}
            <p>
                People on your portal: {$signnet.peopleCount}.
                {if $signnet.seats gt 0}Seats in your package: {$signnet.seats}.{/if}
                {if !$signnet.keepsWithinSeats}You can add more: each person past your package is an extra seat, which
                    you may be charged for.{/if}
            </p>
            <div class="table-responsive"><table class="table table-striped">
                <thead>
                    <tr><th>Name</th><th>Email address</th><th>Role</th><th></th></tr>
                </thead>
                <tbody>
                    {foreach $signnet.people as $person}
                        <tr>
                            <td>{$person.name|escape}</td>
                            <td>{$person.email|escape}</td>
                            <td>{$person.role|escape}</td>
                            <td class="text-right">
                                <form method="post" action="{$signnet.pageUrl|escape}" style="display:inline">
                                    <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
                                    <input type="hidden" name="do" value="invite">
                                    <input type="hidden" name="user" value="{$person.id|escape}">
                                    <button type="submit" class="btn btn-default btn-sm" aria-label="Email a set-password link to {$person.email|escape}">Email a set-password link</button>
                                </form>
                                {if $person.canRemove}
                                    <form method="post" action="{$signnet.pageUrl|escape}" style="display:inline"
                                        data-confirm="Remove {$person.email|escape} from your portal? They can no longer sign in. What they signed and sent stays.">
                                        <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
                                        <input type="hidden" name="do" value="remove">
                                        <input type="hidden" name="user" value="{$person.id|escape}">
                                        <button type="submit" class="btn btn-default btn-sm" aria-label="Remove {$person.email|escape}">Remove</button>
                                    </form>
                                {/if}
                            </td>
                        </tr>
                    {/foreach}
                </tbody>
            </table></div>
        {/if}

        {if $signnet.hasSeatFree}
            <h4>Add a person</h4>
            <form method="post" action="{$signnet.pageUrl|escape}">
                <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
                <input type="hidden" name="do" value="add">
                <div class="form-group">
                    <label for="signnetFirstName">First name</label>
                    <input type="text" class="form-control" id="signnetFirstName" name="first_name" maxlength="50" required
                        value="{$signnet.form.firstName|escape}">
                </div>
                <div class="form-group">
                    <label for="signnetLastName">Last name</label>
                    <input type="text" class="form-control" id="signnetLastName" name="last_name" maxlength="50" required
                        value="{$signnet.form.lastName|escape}">
                </div>
                <div class="form-group">
                    <label for="signnetEmail">Email address</label>
                    <input type="email" class="form-control" id="signnetEmail" name="email" required
                        value="{$signnet.form.email|escape}">
                </div>
                <button type="submit" class="btn btn-primary">Add</button>
                <p class="text-muted">They are sent an email with a link to set a password.</p>
            </form>

            <hr>
            <h4>Add several people</h4>
            <form method="post" action="{$signnet.pageUrl|escape}">
                <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
                <input type="hidden" name="do" value="check_list">
                <div class="form-group">
                    <label for="signnetList">First name, last name, email address: one person on each line</label>
                    <textarea class="form-control" id="signnetList" name="list" rows="6" required
                        placeholder="Ada, Lovelace, ada@example.com">{$signnet.form.list|escape}</textarea>
                    <p class="text-muted">You can paste these three columns from a spreadsheet. You see the list again before
                        anyone is added.</p>
                </div>
                <button type="submit" class="btn btn-default">Check the list</button>
            </form>
        {else}
            <div class="alert alert-info">
                Your package has no seats free.
                {if !empty($packagesupgrade)}
                    <a href="{$signnet.upgradeUrl|escape}">Upgrade it</a> to add more people.
                {else}
                    Contact us to add more people.
                {/if}
            </div>
        {/if}
    {/if}
</div>
{literal}
<script>
document.querySelectorAll('.signnet-page form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        var question = form.getAttribute('data-confirm');
        if (question && !window.confirm(question)) {
            event.preventDefault();
            return;
        }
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
</script>
{/literal}
