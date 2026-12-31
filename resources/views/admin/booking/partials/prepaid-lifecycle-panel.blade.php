<script>
function renderAdminPrepaidLifecyclePanel(bookingId, prepaid, containerSelector) {
    const $box = $(containerSelector);
  if (!prepaid || !prepaid.is_plan_session) {
        $box.empty().hide();
        return;
    }
    const e = prepaid.entitlement || {};
    const csrf = $('meta[name="csrf-token"]').attr('content');
    let html = `<div class="alert alert-info mb-3"><strong>Prepaid session</strong> #${prepaid.session_plan_index || '—'}
        · Valid till: ${e.plan_valid_till || '—'} · ${e.outcome_label || 'Scheduled'}
        ${e.processed_at ? '<br>Recorded: ' + $('<div>').text(e.processed_at).html() : ''}
        ${e.reason ? '<br>Reason: ' + $('<div>').text(e.reason).html() : ''}</div>`;
    if (prepaid.enabled) {
        html += `<div class="d-flex gap-2 mb-3">`;
        if (prepaid.can_cancel_session) {
            html += `<button type="button" class="btn btn-sm btn-outline-danger admin-prepaid-cancel">Cancel session (restore)</button>`;
        }
        if (prepaid.can_record_no_show) {
            html += `<button type="button" class="btn btn-sm btn-outline-secondary admin-prepaid-noshow">Record no-show</button>`;
        }
        html += `</div>`;
    } else {
        html += `<p class="small text-muted">Pro/admin prepaid lifecycle is disabled.</p>`;
    }
    $box.html(html).show();
    $box.find('.admin-prepaid-cancel').on('click', function () {
        const reason = prompt('Cancellation reason (required):');
        if (!reason || !reason.trim()) return;
        $.ajax({
            url: '/admin/prepaid-plans/bookings/' + bookingId + '/cancel-session',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            data: { reason: reason.trim() },
            success: function (res) { alert(res.message || 'Done'); },
            error: function (xhr) { alert((xhr.responseJSON && xhr.responseJSON.message) || 'Request failed'); }
        });
    });
    $box.find('.admin-prepaid-noshow').on('click', function () {
        if (!confirm('Record customer no-show?')) return;
        $.ajax({
            url: '/admin/prepaid-plans/bookings/' + bookingId + '/record-no-show',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            success: function (res) { alert(res.message || 'Done'); },
            error: function (xhr) { alert((xhr.responseJSON && xhr.responseJSON.message) || 'Request failed'); }
        });
    });
}
</script>