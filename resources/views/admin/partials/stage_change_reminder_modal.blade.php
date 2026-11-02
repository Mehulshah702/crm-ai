<div class="modal fade" id="reminderModal" tabindex="-1" aria-labelledby="reminderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="reminderModalLabel">Configure Auto Call Reminder</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-4">
                    <label class="form-label" style="font-weight: 600; font-size: 0.85rem; color: #6c757d;">REMIND ON</label>
                    <p style="font-size: 0.9rem; color: #495057; margin: 0;">Today</p>
                </div>

                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 0.85rem; color: #6c757d;">DETAILS</label>
                    <textarea class="form-control" id="reminderDetails" rows="4" placeholder="Add a note about this reminder..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary btn-sm" id="saveReminderConfigBtn">Save</button>
            </div>
        </div>
    </div>
</div>
