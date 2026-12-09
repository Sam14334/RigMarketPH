<?php
declare(strict_types=1);

function marketplace_reservation_dialog(): void
{
    ?>
    <dialog id="reservation-dialog" aria-labelledby="reservation-dialog-title" class="rm-report-dialog">
        <form id="reservation-form" class="rm-report-form">
            <div>
                <h2 id="reservation-dialog-title" class="rm-report-title">Reserve listing</h2>
                <p class="rm-report-subtitle">Choose a buyer from conversations about this listing.</p>
            </div>
            <fieldset id="reservation-choices" class="space-y-2">
                <legend class="sr-only">Reservation buyer</legend>
                <div id="reservation-candidates" class="space-y-2"></div>
                <label id="reservation-unassigned" class="hidden flex items-center gap-2 rounded-lg border border-slate-600 p-3">
                    <input type="radio" name="reservation-buyer" value="" required>
                    <span>Reserve without a buyer</span>
                </label>
            </fieldset>
            <p id="reservation-dialog-status" class="rm-report-subtitle" role="status"></p>
            <button id="reservation-more" type="button" class="hidden rm-report-cancel disabled:opacity-50">Load more</button>
            <p id="reservation-dialog-error" class="rm-report-error" role="alert"></p>
            <div class="rm-report-actions">
                <button id="reservation-cancel" type="button" class="rm-report-cancel disabled:opacity-50">Cancel</button>
                <button id="reservation-confirm" type="submit" class="rm-report-submit disabled:opacity-50" disabled>Confirm reservation</button>
            </div>
        </form>
    </dialog>
    <?php
}
