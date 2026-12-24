{* The people on a customer's portal, shown in place of the service's Overview. Variables come from
   Customer\CustomerArea and Customer\PeoplePage, and $signnet.text holds the texts of texts.php. *}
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

    {if $signnet.toConfirm}
        <h4>{$signnet.confirmTitle|escape}</h4>
        <p>{$signnet.text.people_new_are_emailed|escape}</p>
        <table class="table table-striped">
            <thead>
                <tr><th>{$signnet.text.people_name|escape}</th><th>{$signnet.text.people_email|escape}</th></tr>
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
            <button type="submit" class="btn btn-primary">{$signnet.text.people_add|escape}</button>
            <a class="btn btn-default" href="{$signnet.pageUrl|escape}">{$signnet.text.people_cancel|escape}</a>
        </form>
    {else}
        {if $signnet.people !== null}
            <p>{$signnet.summary|escape}</p>
            <div class="table-responsive"><table class="table table-striped">
                <thead>
                    <tr>
                        <th>{$signnet.text.people_name|escape}</th>
                        <th>{$signnet.text.people_email|escape}</th>
                        <th>{$signnet.text.people_role|escape}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    {foreach $signnet.people as $person}
                        <tr>
                            <td>{$person.name|escape}</td>
                            <td id="signnet-email-{$person.id|escape}">{$person.email|escape}</td>
                            <td>{$person.role|escape}</td>
                            <td class="text-right">
                                <form method="post" action="{$signnet.pageUrl|escape}" style="display:inline">
                                    <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
                                    <input type="hidden" name="do" value="invite">
                                    <input type="hidden" name="user" value="{$person.id|escape}">
                                    <button type="submit" class="btn btn-default btn-sm" id="signnet-invite-{$person.id|escape}" aria-labelledby="signnet-invite-{$person.id|escape} signnet-email-{$person.id|escape}">{$signnet.text.people_invite|escape}</button>
                                </form>
                                {if $person.canRemove}
                                    <form method="post" action="{$signnet.pageUrl|escape}" style="display:inline"
                                        data-confirm="{$person.removeQuestion|escape}">
                                        <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
                                        <input type="hidden" name="do" value="remove">
                                        <input type="hidden" name="user" value="{$person.id|escape}">
                                        <button type="submit" class="btn btn-default btn-sm" id="signnet-remove-{$person.id|escape}" aria-labelledby="signnet-remove-{$person.id|escape} signnet-email-{$person.id|escape}">{$signnet.text.people_remove|escape}</button>
                                    </form>
                                {/if}
                            </td>
                        </tr>
                    {/foreach}
                </tbody>
            </table></div>
        {/if}

        {if $signnet.hasSeatFree}
            <h4>{$signnet.text.people_add_title|escape}</h4>
            <form method="post" action="{$signnet.pageUrl|escape}">
                <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
                <input type="hidden" name="do" value="add">
                <div class="form-group">
                    <label for="signnetFirstName">{$signnet.text.people_first_name|escape}</label>
                    <input type="text" class="form-control" id="signnetFirstName" name="first_name" maxlength="50" required
                        value="{$signnet.form.firstName|escape}">
                </div>
                <div class="form-group">
                    <label for="signnetLastName">{$signnet.text.people_last_name|escape}</label>
                    <input type="text" class="form-control" id="signnetLastName" name="last_name" maxlength="50" required
                        value="{$signnet.form.lastName|escape}">
                </div>
                <div class="form-group">
                    <label for="signnetEmail">{$signnet.text.people_email|escape}</label>
                    <input type="email" class="form-control" id="signnetEmail" name="email" required
                        value="{$signnet.form.email|escape}">
                </div>
                <button type="submit" class="btn btn-primary">{$signnet.text.people_add|escape}</button>
                <p class="text-muted">{$signnet.text.people_add_help|escape}</p>
            </form>

            <hr>
            <h4>{$signnet.text.people_list_title|escape}</h4>
            <form method="post" action="{$signnet.pageUrl|escape}">
                <input type="hidden" name="token" value="{$signnet.csrfToken|escape}">
                <input type="hidden" name="do" value="check_list">
                <div class="form-group">
                    <label for="signnetList">{$signnet.text.people_list_label|escape}</label>
                    <textarea class="form-control" id="signnetList" name="list" rows="6" required
                        placeholder="{$signnet.text.people_list_example|escape}">{$signnet.form.list|escape}</textarea>
                    <p class="text-muted">{$signnet.text.people_list_help|escape}</p>
                </div>
                <button type="submit" class="btn btn-default">{$signnet.text.people_list_check|escape}</button>
            </form>
        {else}
            <div class="alert alert-info">
                {$signnet.text.people_full|escape}
                {if !empty($packagesupgrade)}
                    <a href="{$signnet.upgradeUrl|escape}">{$signnet.text.people_upgrade|escape}</a>
                {else}
                    {$signnet.text.people_contact|escape}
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
