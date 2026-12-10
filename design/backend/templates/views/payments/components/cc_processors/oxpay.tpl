<div class="control-group">
    <label class="control-label" for="oxpay_api_url">{__("oxpay.api_url")}:</label>
    <div class="controls">
        <input type="text"
               name="payment_data[processor_params][api_url]"
               id="oxpay_api_url"
               value="{$processor_params.api_url|default:'https://oxwallet.app'}"
               class="input-large" />
        <p class="muted description">{__("oxpay.api_url_desc")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label cm-required" for="oxpay_api_key">{__("oxpay.api_key")}:</label>
    <div class="controls">
        <input type="password"
               name="payment_data[processor_params][api_key]"
               id="oxpay_api_key"
               value="{$processor_params.api_key}"
               class="input-large"
               autocomplete="new-password" />
        <p class="muted description">{__("oxpay.api_key_desc")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label" for="oxpay_webhook_secret">{__("oxpay.webhook_secret")}:</label>
    <div class="controls">
        <input type="password"
               name="payment_data[processor_params][webhook_secret]"
               id="oxpay_webhook_secret"
               value="{$processor_params.webhook_secret}"
               class="input-large"
               autocomplete="new-password" />
        <p class="muted description">
            {__("oxpay.webhook_secret_desc")}
            <code>{"payment_notification.webhook?payment=oxpay"|fn_url:"C":"https"}</code>
        </p>
    </div>
</div>

<div class="control-group">
    <label class="control-label" for="oxpay_custody_mode">{__("oxpay.custody_mode")}:</label>
    <div class="controls">
        <select name="payment_data[processor_params][custody_mode]" id="oxpay_custody_mode">
            <option value="" {if $processor_params.custody_mode == ""}selected="selected"{/if}>{__("oxpay.custody_default")}</option>
            <option value="non_custodial" {if $processor_params.custody_mode == "non_custodial"}selected="selected"{/if}>{__("oxpay.custody_non_custodial")}</option>
            <option value="custodial" {if $processor_params.custody_mode == "custodial"}selected="selected"{/if}>{__("oxpay.custody_custodial")}</option>
        </select>
        <p class="muted description">{__("oxpay.custody_mode_desc")}</p>
    </div>
</div>
