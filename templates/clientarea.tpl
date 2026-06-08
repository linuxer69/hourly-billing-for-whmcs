<div class="row">
    <div class="col-md-12">
        <h2>My Hourly Servers</h2>
        <p class="text-muted">View your hourly server usage and remaining balance.</p>
    </div>
</div>

{if isset($error) && $error}
    <div class="alert alert-danger">{$error}</div>
{else}

<div class="row" style="margin-bottom:20px;">
    <div class="col-md-4">
        <div class="panel panel-default">
            <div class="panel-heading"><strong>Current Credit</strong></div>
            <div class="panel-body" style="font-size:22px;">
                {$credit}
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="panel panel-default">
            <div class="panel-heading"><strong>Hourly Burn Rate</strong></div>
            <div class="panel-body" style="font-size:22px;">
                {$hourlyBurnRate} / hour
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="panel {if $lowBalance}panel-danger{else}panel-default{/if}">
            <div class="panel-heading"><strong>Estimated Time Left</strong></div>
            <div class="panel-body" style="font-size:22px;">
                {$hoursRemaining} hours
                <br><small class="text-muted">until {$runsOutAt}</small>
            </div>
        </div>
    </div>
</div>

{if $lowBalance}
<div class="alert alert-warning">
    <strong>Low Balance!</strong> Your credit will run out in less than 24 hours.
    Please <a href="clientarea.php?action=addfunds">add funds</a> to keep your servers running.
</div>
{/if}

{if $hasServices}

<!-- FILTER + SEARCH BAR -->
<div class="row" style="margin-bottom:15px;">
    <div class="col-md-6">
        <div class="btn-group" role="group" id="statusFilterGroup">
            <button type="button" class="btn btn-default active" data-filter="all">All</button>
            <button type="button" class="btn btn-default" data-filter="Active">Active</button>
            <button type="button" class="btn btn-default" data-filter="Suspended">Suspended</button>
            <button type="button" class="btn btn-default" data-filter="Terminated">Terminated</button>
        </div>
    </div>
    <div class="col-md-6">
        <input type="text" id="serverSearch" class="form-control"
               placeholder="Search by product, domain, status...">
    </div>
</div>

<table class="table table-striped table-bordered" id="hourlyServersTable">
    <thead>
        <tr>
            <th class="sortable" data-col="0">Product &#8597;</th>
            <th class="sortable" data-col="1">Domain / Hostname &#8597;</th>
            <th class="sortable" data-col="2">Status &#8597;</th>
            <th class="sortable" data-col="3">Hourly Rate &#8597;</th>
            <th class="sortable" data-col="4">Hours Used &#8597;</th>
            <th class="sortable" data-col="5">Total Spent &#8597;</th>
            <th class="sortable" data-col="6">Created &#8597;</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        {foreach from=$services item=s}
        <tr data-status="{$s['status']}">
            <td>{$s['product_name']}</td>
            <td>{$s['domain']}</td>
            <td>
                {if $s['status'] eq 'Active'}
                    <span class="label label-success">Active</span>
                {elseif $s['status'] eq 'Suspended'}
                    <span class="label label-warning">Suspended</span>
                {elseif $s['status'] eq 'Terminated'}
                    <span class="label label-danger">Terminated</span>
                {else}
                    <span class="label label-default">{$s['status']}</span>
                {/if}
            </td>
            <td>{$s['hourly_rate']}</td>
            <td data-sort="{$s['hours_used']}">{$s['hours_used']} hours</td>
            <td data-sort="{$s['total_spent']}">{$s['total_spent']}</td>
            <td>{$s['created_at']}</td>
            <td>
                {if $s['status'] eq 'Active' || $s['status'] eq 'Suspended'}
                    <a href="clientarea.php?action=productdetails&id={$s['service_id']}"
                       class="btn btn-sm btn-primary">
                        <i class="fas fa-cog"></i> Manage
                    </a>
                {else}
                    <span class="text-muted">&mdash;</span>
                {/if}
            </td>
        </tr>
        {/foreach}
    </tbody>
</table>

<p class="text-muted"><small id="resultCount"></small></p>

{else}
<div class="alert alert-info">
    You don't have any active hourly servers yet.
    <a href="cart.php">Order one now</a>.
</div>
{/if}

<div class="text-center" style="margin-top:20px;">
    <a href="clientarea.php?action=addfunds" class="btn btn-primary">Add Funds</a>
</div>

{/if}

<style>
#hourlyServersTable th.sortable { cursor: pointer; user-select: none; }
#hourlyServersTable th.sortable:hover { background-color: #f0f0f0; }
#statusFilterGroup .btn.active { background-color: #337ab7; color: #fff; }
</style>

<script>
(function () {
    var table = document.getElementById('hourlyServersTable');
    if (!table) return;

    var tbody = table.querySelector('tbody');
    var allRows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
    var currentFilter = 'all';
    var searchTerm = '';

    function updateView() {
        var visible = 0;
        allRows.forEach(function (row) {
            var status = row.getAttribute('data-status');
            var text = row.textContent.toLowerCase();

            var matchFilter = (currentFilter === 'all' || status === currentFilter);
            var matchSearch = (searchTerm === '' || text.indexOf(searchTerm) !== -1);

            if (matchFilter && matchSearch) {
                row.style.display = '';
                visible++;
            } else {
                row.style.display = 'none';
            }
        });
        var counter = document.getElementById('resultCount');
        if (counter) {
            counter.textContent = 'Showing ' + visible + ' of ' + allRows.length + ' servers';
        }
    }

    // Status filter buttons.
    var filterBtns = document.querySelectorAll('#statusFilterGroup .btn');
    filterBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            filterBtns.forEach(function (b) { b.classList.remove('active'); });
            this.classList.add('active');
            currentFilter = this.getAttribute('data-filter');
            updateView();
        });
    });

    // Search box.
    var searchBox = document.getElementById('serverSearch');
    if (searchBox) {
        searchBox.addEventListener('keyup', function () {
            searchTerm = this.value.toLowerCase();
            updateView();
        });
    }

    // Column sorting.
    var headers = table.querySelectorAll('th.sortable');
    headers.forEach(function (th) {
        var asc = true;
        th.addEventListener('click', function () {
            var col = parseInt(this.getAttribute('data-col'), 10);
            var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));

            rows.sort(function (a, b) {
                var cellA = a.children[col];
                var cellB = b.children[col];

                // Use data-sort attribute if present (for numeric columns).
                var valA = cellA.getAttribute('data-sort');
                var valB = cellB.getAttribute('data-sort');

                if (valA !== null && valB !== null) {
                    valA = parseFloat(valA);
                    valB = parseFloat(valB);
                } else {
                    valA = cellA.textContent.trim().toLowerCase();
                    valB = cellB.textContent.trim().toLowerCase();
                }

                if (valA < valB) return asc ? -1 : 1;
                if (valA > valB) return asc ? 1 : -1;
                return 0;
            });

            asc = !asc;
            rows.forEach(function (row) { tbody.appendChild(row); });
        });
    });

    // Initial count.
    updateView();
})();

<!-- TLFHost Branding Footer -->
<div class="row" style="margin-top:30px;">
    <div class="col-md-12 text-center">
        <hr>
        <p class="text-muted" style="font-size:12px;">
            Powered by
            <a href="https://tlfhost.com/hourllyblingwhmcs.html" target="_blank" rel="noopener">
                <strong>Hourly Billing for WHMCS</strong>
            </a>
            &mdash; a free module by
            <a href="https://tlfhost.com" target="_blank" rel="noopener">TLFHost</a>.
            <br>
            Need pay-as-you-go VPS?
            <a href="https://tlfhost.com" target="_blank" rel="noopener">Try TLFHost hourly servers</a>.
        </p>
    </div>
</div>

</script>