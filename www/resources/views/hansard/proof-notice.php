<?php

/**
 * @file
 * Notice shown above Hansard for a day the Parliament has only published as a proof.
 * hansard.proof = true means the text was NOT final when we fetched it: wording, speaker
 * attribution and division votes may differ in the final version the Parliament publishes.
 * $flush, when true, drops the margins for a page that spaces its own content.
 */
?>
<div role="note" class="<?php echo empty($flush) ? 'mx-3 my-4 md:mx-6 ' : '' ?>rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-slate-900">
    <p class="font-semibold">This is a proof (draft) Hansard, not the final version.</p>
    <p class="mt-1">The Parliament had not yet published the final text for this day when we fetched it, so the wording, who said what and the results of divisions may differ from the final text.</p>
</div>
