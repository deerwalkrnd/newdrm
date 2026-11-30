<?php

return [

    /*
    | How many months back HR/managers may set a leave's start date when
    | editing an existing leave request. 0 means no past dates (today onward).
    */
    'edit_backdate_months' => max(0, (int) env('LEAVE_EDIT_BACKDATE_MONTHS', 1)),

];
