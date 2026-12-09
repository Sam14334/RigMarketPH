<?php
declare(strict_types=1);

function marketplace_offer_dialog(): void
{
    ?>
    <dialog id="offer-dialog" aria-labelledby="offer-dialog-title" aria-describedby="offer-dialog-context" class="rm-report-dialog">
        <form id="offer-form" class="rm-report-form">
            <div>
                <h2 id="offer-dialog-title" class="rm-report-title"></h2>
                <p id="offer-dialog-context" class="rm-report-subtitle"></p>
            </div>
            <div class="rm-report-field">
                <label for="offer-amount" class="rm-report-label">Offer amount (₱)</label>
                <input id="offer-amount" class="rm-report-control" type="text" inputmode="decimal" required
                       maxlength="13" pattern="[0-9]{1,10}([.][0-9]{1,2})?" placeholder="e.g. 7500.00" autofocus>
            </div>
            <p id="offer-dialog-error" class="rm-report-error" role="alert"></p>
            <div class="rm-report-actions">
                <button id="offer-dialog-cancel" type="button" class="rm-report-cancel disabled:opacity-50">Cancel</button>
                <button id="offer-dialog-submit" type="submit" class="rm-report-submit disabled:opacity-50"></button>
            </div>
        </form>
    </dialog>
    <?php
}
