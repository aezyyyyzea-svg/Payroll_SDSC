<?php
require __DIR__ . '/../config/db.php';
$res = $conn->query("SELECT id, emp_id, pay_date, basic_pay, COALESCE(tax,0) as tax, COALESCE(sss,0) as sss, COALESCE(philhealth,0) as philhealth, COALESCE(pagibig,0) as pagibig, COALESCE(deductions,0) as deductions, COALESCE(net_pay,0) as net_pay FROM payrolls ORDER BY id DESC LIMIT 20");
while($r = $res->fetch_assoc()){
    echo "id={$r['id']} emp_id={$r['emp_id']} date={$r['pay_date']} basic={$r['basic_pay']} tax={$r['tax']} sss={$r['sss']} ph={$r['philhealth']} pag={$r['pagibig']} deductions={$r['deductions']} net={$r['net_pay']}".PHP_EOL;
}
return 0;
