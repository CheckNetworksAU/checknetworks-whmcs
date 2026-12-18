{* Check Networks: the service's state, its order and appointment, and its credentials. *}
<div class="checknetworks-service">
    <h4>{$cnProduct|escape}</h4>
    <table class="table table-sm">
        <tr>
            <th>Status</th>
            <td>
                {if $cnState eq 'active'}Active
                {elseif $cnState eq 'ordered'}On order
                {elseif $cnState eq 'suspended'}Suspended
                {elseif $cnState eq 'terminating'}Being cancelled
                {elseif $cnState eq 'terminated'}Cancelled
                {elseif $cnState eq 'failed'}Order failed
                {else}{$cnState|escape|capitalize}{/if}
            </td>
        </tr>
        {if $cnRef}
        <tr><th>Service</th><td>{$cnRef|escape}</td></tr>
        {/if}
        {if $cnStatus.order.status}
        <tr><th>Order</th><td>{$cnStatus.order.status|escape}{if $cnStatus.order.statusReason} — {$cnStatus.order.statusReason|escape}{/if}</td></tr>
        {/if}
        {if $cnStatus.order.appointmentId}
        <tr><th>Appointment</th><td>{$cnStatus.order.appointmentId|escape}</td></tr>
        {/if}
        {if $cnStatus.order.actionRequired.reason eq 'appointmentRequired'}
        <tr><th>Next step</th><td>An appointment is needed. Your provider will be in touch to book it.</td></tr>
        {/if}
        {foreach from=$cnCredentials key=label item=value}
        <tr><th>{$label|escape}</th><td><code>{$value|escape}</code></td></tr>
        {/foreach}
    </table>
</div>
