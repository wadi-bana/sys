<?php
/**
 * ============================================================================
 * شركة وادي بناء للنقل الدولي - الملف الموحد الكامل (PHP Backend API + Frontend UI)
 * متوافق بالكامل مع هيكل بيانات النظام الموحد وقاعدة بيانات Firebase RTDB
 * الرابط: https://wadi-bana-b585b-default-rtdb.firebaseio.com/
 * ============================================================================
 */

if (isset($_GET['action'])) {
    /**
     * ============================================================================
     * شركة وادي بناء للنقل الدولي - الخلفية البرمجية (PHP Backend API)
     * متوافقة بالكامل مع هيكل بيانات النظام الموحد وقاعدة بيانات Firebase RTDB
     * الرابط: https://wadi-bana-b585b-default-rtdb.firebaseio.com/
     * ============================================================================
     */

    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }

    // إعدادات الاتصال بقاعدة بيانات Firebase Realtime Database
    define('FIREBASE_DB_URL', 'https://wadi-bana-b585b-default-rtdb.firebaseio.com');
    // ضع رمز السرية (Database Secret) أو Auth Token هنا إذا كانت قواعد الأمان في فيربيس مقيدة
    define('FIREBASE_AUTH_SECRET', '');

    /**
     * دالة إرسال الطلبات إلى Firebase REST API عبر cURL
     */
    function firebaseRequest(string $path, string $method = 'GET', $data = null): array
    {
        $cleanPath = trim($path, '/');
        $url = FIREBASE_DB_URL . ($cleanPath !== '' ? '/' . $cleanPath : '') . '.json';

        if (FIREBASE_AUTH_SECRET !== '') {
            $url .= '?auth=' . urlencode(FIREBASE_AUTH_SECRET);
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        $headers = ['Content-Type: application/json; charset=utf-8'];

        if ($data !== null && in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
            $jsonPayload = json_encode($data, JSON_UNESCAPED_UNICODE);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
            $headers[] = 'Content-Length: ' . strlen($jsonPayload);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            return [
                'success' => false,
                'status' => 500,
                'error' => 'خطأ في الاتصال بـ Firebase: ' . $curlError
            ];
        }

        $decoded = json_decode($response, true);

        if ($httpCode >= 400) {
            return [
                'success' => false,
                'status' => $httpCode,
                'error' => $decoded['error'] ?? 'فشل طلب Firebase',
                'raw' => $decoded
            ];
        }

        return [
            'success' => true,
            'status' => $httpCode,
            'data' => $decoded
        ];
    }

    /**
     * قراءة مدخلات JSON من الطلب
     */
    function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        if (!$raw) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * إرسال استجابة JSON موحدة
     */
    function sendResponse(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * تهيئة المصفوفات القادمة من Firebase (تجنب القيم الفارغة أو المفاتيح المتقطعة)
     */
    function normalizeList($val): array
    {
        if (!is_array($val)) {
            return [];
        }
        return array_values(array_filter($val, fn($item) => $item !== null));
    }

    /**
     * حساب الأرقام التسلسلية التالية تلقائياً بنفس منطق الواجهة الأمامية
     */
    function recalculateSequenceNumbers(array &$db): void
    {
        // 1. التذاكر (تبدأ من 115 كحد أدنى)
        $maxTicket = 114;
        foreach ($db['passengers'] ?? [] as $p) {
            $idNum = (int)($p['id'] ?? 0);
            if ($idNum > $maxTicket) {
                $maxTicket = $idNum;
            }
            if (!empty($p['extraPassengers']) && is_array($p['extraPassengers'])) {
                foreach ($p['extraPassengers'] as $ex) {
                    $exNum = (int)($ex['ticketNo'] ?? 0);
                    if ($exNum > $maxTicket) {
                        $maxTicket = $exNum;
                    }
                }
            }
        }
        $db['nextTicketNo'] = $maxTicket + 1;

        // 2. فواتير الشحن (تبدأ من 158 كحد أدنى)
        $maxCargo = 157;
        foreach ($db['cargo'] ?? [] as $c) {
            $cNum = (int)($c['id'] ?? 0);
            if ($cNum > $maxCargo) {
                $maxCargo = $cNum;
            }
        }
        $db['nextCargoNo'] = $maxCargo + 1;

        // 3. فواتير الذمم الآجلة
        $maxDebt = 0;
        foreach ($db['debtInvoices'] ?? [] as $d) {
            $dNum = (int)($d['id'] ?? 0);
            if ($dNum > $maxDebt) {
                $maxDebt = $dNum;
            }
        }
        $db['nextDebtInvNo'] = $maxDebt + 1;

        // 4. تأشيرات العبور
        $maxTransit = 0;
        foreach ($db['transitVisas'] ?? [] as $t) {
            $tNum = (int)($t['id'] ?? 0);
            if ($tNum > $maxTransit) {
                $maxTransit = $tNum;
            }
        }
        $db['nextTransitNo'] = $maxTransit + 1;
    }

    /**
     * جلب هيكل البيانات الكامل من العقدة الرئيسية systemUnifiedData
     */
    function fetchUnifiedData(): array
    {
        $res = firebaseRequest('systemUnifiedData', 'GET');
        if (!$res['success']) {
            sendResponse($res, $res['status']);
        }

        $raw = is_array($res['data']) ? $res['data'] : [];
        return [
            'trips'         => normalizeList($raw['trips'] ?? []),
            'drivers'       => normalizeList($raw['drivers'] ?? []),
            'employees'     => normalizeList($raw['employees'] ?? []),
            'passengers'    => normalizeList($raw['passengers'] ?? []),
            'cargo'         => normalizeList($raw['cargo'] ?? []),
            'vouchers'      => normalizeList($raw['vouchers'] ?? []),
            'debtInvoices'  => normalizeList($raw['debtInvoices'] ?? []),
            'transitVisas'  => normalizeList($raw['transitVisas'] ?? []),
            'nextTicketNo'  => $raw['nextTicketNo'] ?? 141,
            'nextCargoNo'   => $raw['nextCargoNo'] ?? 158,
            'nextDebtInvNo' => $raw['nextDebtInvNo'] ?? 2,
            'nextTransitNo' => $raw['nextTransitNo'] ?? 1,
            '_lastUpdated'  => $raw['_lastUpdated'] ?? (int)(microtime(true) * 1000),
        ];
    }

    /**
     * حفظ هيكل البيانات الكامل إلى Firebase
     */
    function saveUnifiedData(array $db): array
    {
        recalculateSequenceNumbers($db);
        $db['_lastUpdated'] = (int)(microtime(true) * 1000);
        return firebaseRequest('systemUnifiedData', 'PUT', $db);
    }

    // ============================================================================
    // موجه الطلبات (API Router)
    // ============================================================================
    $action = $_GET['action'] ?? 'status';
    $method = $_SERVER['REQUEST_METHOD'];
    $input  = getJsonInput();

    // الأقسام المدعومة داخل systemUnifiedData
    $allowedCollections = [
        'trips',
        'drivers',
        'employees',
        'passengers',
        'cargo',
        'vouchers',
        'debtInvoices',
        'transitVisas'
    ];

    switch ($action) {
        // 1. فحص حالة الاتصال بقاعدة بيانات Firebase
        case 'status':
            $ping = firebaseRequest('systemUnifiedData/_lastUpdated', 'GET');
            sendResponse([
                'success' => $ping['success'],
                'service' => 'Wadi Bina International Transport PHP Backend',
                'firebase_url' => FIREBASE_DB_URL,
                'connected' => $ping['success'],
                'last_updated' => $ping['data'] ?? null,
                'endpoints' => [
                    'GET  ?action=sync' => 'جلب جميع بيانات النظام الموحد',
                    'POST ?action=sync' => 'مزامنة وحفظ بيانات النظام الموحد بالكامل',
                    'POST ?action=login' => 'تسجيل الدخول والتحقق من المستخدمين في systemUsers',
                    'GET  ?action=users' => 'جلب قائمة المستخدمين',
                    'POST ?action=save_user' => 'إضافة أو تعديل مستخدم',
                    'GET  ?action=list&collection=passengers' => 'جلب سجلات قسم معين (trips, passengers, cargo, drivers, employees, vouchers, debtInvoices, transitVisas)',
                    'POST ?action=save_item&collection=passengers' => 'إضافة أو تعديل سجل داخل قسم معين',
                    'POST ?action=delete_item&collection=passengers' => 'حذف سجل عبر id',
                    'GET  ?action=dashboard_stats' => 'حساب إحصائيات لوحة التحكم والصندوق المالي'
                ]
            ]);
            break;

        // 2. جلب أو مزامنة كامل قاعدة البيانات (systemUnifiedData)
        case 'sync':
            if ($method === 'GET') {
                $db = fetchUnifiedData();
                sendResponse(['success' => true, 'data' => $db]);
            } elseif ($method === 'POST' || $method === 'PUT') {
                if (empty($input)) {
                    sendResponse(['success' => false, 'error' => 'لا توجد بيانات مرسلة للمزامنة'], 400);
                }
                $db = [
                    'trips'         => normalizeList($input['trips'] ?? []),
                    'drivers'       => normalizeList($input['drivers'] ?? []),
                    'employees'     => normalizeList($input['employees'] ?? []),
                    'passengers'    => normalizeList($input['passengers'] ?? []),
                    'cargo'         => normalizeList($input['cargo'] ?? []),
                    'vouchers'      => normalizeList($input['vouchers'] ?? []),
                    'debtInvoices'  => normalizeList($input['debtInvoices'] ?? []),
                    'transitVisas'  => normalizeList($input['transitVisas'] ?? []),
                    'nextTicketNo'  => $input['nextTicketNo'] ?? 141,
                    'nextCargoNo'   => $input['nextCargoNo'] ?? 158,
                    'nextDebtInvNo' => $input['nextDebtInvNo'] ?? 2,
                    'nextTransitNo' => $input['nextTransitNo'] ?? 1,
                ];
                $saveRes = saveUnifiedData($db);
                sendResponse($saveRes, $saveRes['status']);
            }
            break;

        // 3. تسجيل الدخول والتحقق من المستخدمين (systemUsers)
        case 'login':
            $username = trim($input['username'] ?? $_POST['username'] ?? '');
            $password = trim($input['password'] ?? $_POST['password'] ?? '');

            if ($username === '' || $password === '') {
                sendResponse(['success' => false, 'error' => 'يرجى إدخال اسم المستخدم وكلمة المرور'], 400);
            }

            $usersRes = firebaseRequest('systemUsers', 'GET');
            $users = normalizeList($usersRes['data'] ?? []);

            // المستخدمون الافتراضيون في حال كانت العقدة فارغة لأول مرة
            if (empty($users)) {
                $users = [
                    ['username' => 'محمود', 'password' => '102030', 'role' => 'مدير عام', 'branch' => 'فرع عجمان'],
                    ['username' => 'وليد السيد', 'password' => '708090', 'role' => 'مدير عام', 'branch' => 'فرع عجمان'],
                    ['username' => 'يوسف', 'password' => '405060', 'role' => 'موظف', 'branch' => 'فرع اليمن'],
                    ['username' => 'خالد', 'password' => '056054', 'role' => 'مدير عام', 'branch' => 'فرع عجمان']
                ];
                firebaseRequest('systemUsers', 'PUT', $users);
            }

            foreach ($users as $u) {
                if (($u['username'] ?? '') === $username && ($u['password'] ?? '') === $password) {
                    $safeUser = $u;
                    unset($safeUser['password']);
                    sendResponse([
                        'success' => true,
                        'message' => 'تم تسجيل الدخول بنجاح',
                        'user' => $safeUser
                    ]);
                }
            }

            sendResponse(['success' => false, 'error' => 'بيانات الدخول غير صحيحة'], 401);
            break;

        // 4. جلب المستخدمين
        case 'users':
            $usersRes = firebaseRequest('systemUsers', 'GET');
            $users = normalizeList($usersRes['data'] ?? []);
            sendResponse(['success' => true, 'users' => $users]);
            break;

        // 5. إضافة أو تعديل مستخدم
        case 'save_user':
            $username = trim($input['username'] ?? '');
            $password = trim($input['password'] ?? '');
            $role     = trim($input['role'] ?? 'موظف');
            $branch   = trim($input['branch'] ?? 'فرع عجمان');
            $origName = trim($input['originalUsername'] ?? $username);

            if ($username === '' || $password === '') {
                sendResponse(['success' => false, 'error' => 'اسم المستخدم وكلمة المرور مطلوبان'], 400);
            }

            $usersRes = firebaseRequest('systemUsers', 'GET');
            $users = normalizeList($usersRes['data'] ?? []);
            $updated = false;

            foreach ($users as &$u) {
                if (($u['username'] ?? '') === $origName) {
                    $u['username'] = $username;
                    $u['password'] = $password;
                    $u['role']     = $role;
                    $u['branch']   = $branch;
                    $updated = true;
                    break;
                }
            }
            unset($u);

            if (!$updated) {
                $users[] = [
                    'username' => $username,
                    'password' => $password,
                    'role'     => $role,
                    'branch'   => $branch
                ];
            }

            $saveRes = firebaseRequest('systemUsers', 'PUT', $users);
            sendResponse([
                'success' => $saveRes['success'],
                'message' => $updated ? 'تم تحديث بيانات المستخدم' : 'تم إضافة المستخدم بنجاح',
                'users' => $users
            ]);
            break;

        // 6. جلب سجلات قسم محدد مع دعم الفلترة حسب الفرع أو البحث
        case 'list':
            $collection = $_GET['collection'] ?? '';
            if (!in_array($collection, $allowedCollections, true)) {
                sendResponse(['success' => false, 'error' => 'اسم القسم غير صالح'], 400);
            }

            $db = fetchUnifiedData();
            $items = $db[$collection];

            $branch = trim($_GET['branch'] ?? '');
            if ($branch !== '' && $branch !== 'ALL') {
                $items = array_values(array_filter($items, fn($row) => ($row['branch'] ?? '') === $branch));
            }

            $q = mb_strtolower(trim($_GET['q'] ?? ''), 'UTF-8');
            if ($q !== '') {
                $items = array_values(array_filter($items, function ($row) use ($q) {
                    $haystack = mb_strtolower(json_encode($row, JSON_UNESCAPED_UNICODE), 'UTF-8');
                    return mb_strpos($haystack, $q) !== false;
                }));
            }

            sendResponse([
                'success' => true,
                'collection' => $collection,
                'count' => count($items),
                'items' => $items
            ]);
            break;

        // 7. إضافة أو تعديل سجل داخل أي قسم (تذكرة، فاتورة شحن، رحلة، سند، إلخ)
        case 'save_item':
            $collection = $_GET['collection'] ?? ($input['collection'] ?? '');
            if (!in_array($collection, $allowedCollections, true)) {
                sendResponse(['success' => false, 'error' => 'اسم القسم غير صالح'], 400);
            }

            $item = $input['item'] ?? $input;
            unset($item['collection']);

            if (empty($item) || !is_array($item)) {
                sendResponse(['success' => false, 'error' => 'بيانات السجل فارغة'], 400);
            }

            $db = fetchUnifiedData();
            $nowStr = date('Y-m-d H:i');
            $author = $item['updatedBy'] ?? $item['createdBy'] ?? 'PHP Backend';

            // توليد رقم معرف تلقائي إذا لم يكن موجوداً
            if (empty($item['id'])) {
                if ($collection === 'passengers') {
                    $item['id'] = (string)$db['nextTicketNo'];
                } elseif ($collection === 'cargo') {
                    $item['id'] = (string)$db['nextCargoNo'];
                } elseif ($collection === 'debtInvoices') {
                    $item['id'] = (string)$db['nextDebtInvNo'];
                } elseif ($collection === 'transitVisas') {
                    $item['id'] = (string)$db['nextTransitNo'];
                } else {
                    $item['id'] = substr($collection, 0, 3) . '_' . (int)(microtime(true) * 1000);
                }
            } else {
                $item['id'] = (string)$item['id'];
            }

            $foundIndex = -1;
            foreach ($db[$collection] as $idx => $existing) {
                if ((string)($existing['id'] ?? '') === $item['id']) {
                    $foundIndex = $idx;
                    break;
                }
            }

            if ($foundIndex !== -1) {
                $existing = $db[$collection][$foundIndex];
                $auditLog = $existing['auditLog'] ?? [];
                $auditLog[] = [
                    'action' => 'تعديل عبر الخلفية البرمجية (API)',
                    'user'   => $author,
                    'time'   => $nowStr
                ];
                $item['createdBy'] = $existing['createdBy'] ?? $author;
                $item['createdAt'] = $existing['createdAt'] ?? $nowStr;
                $item['auditLog']  = $auditLog;
                $db[$collection][$foundIndex] = array_merge($existing, $item);
            } else {
                $item['createdBy'] = $item['createdBy'] ?? $author;
                $item['createdAt'] = $item['createdAt'] ?? $nowStr;
                $item['auditLog']  = $item['auditLog'] ?? [[
                    'action' => 'إنشاء السجل',
                    'user'   => $item['createdBy'],
                    'time'   => $item['createdAt']
                ]];
                array_unshift($db[$collection], $item);
            }

            $saveRes = saveUnifiedData($db);
            sendResponse([
                'success' => $saveRes['success'],
                'message' => $foundIndex !== -1 ? 'تم تحديث السجل بنجاح' : 'تم إضافة السجل بنجاح',
                'item' => $item,
                'sequences' => [
                    'nextTicketNo'  => $db['nextTicketNo'],
                    'nextCargoNo'   => $db['nextCargoNo'],
                    'nextDebtInvNo' => $db['nextDebtInvNo'],
                    'nextTransitNo' => $db['nextTransitNo'],
                ]
            ], $saveRes['status']);
            break;

        // 8. حذف سجل من قسم معين
        case 'delete_item':
            $collection = $_GET['collection'] ?? ($input['collection'] ?? '');
            $id = (string)($_GET['id'] ?? ($input['id'] ?? ''));

            if (!in_array($collection, $allowedCollections, true) || $id === '') {
                sendResponse(['success' => false, 'error' => 'يرجى تحديد القسم ورقم السجل id'], 400);
            }

            $db = fetchUnifiedData();
            $beforeCount = count($db[$collection]);
            $db[$collection] = array_values(array_filter(
                $db[$collection],
                fn($row) => (string)($row['id'] ?? '') !== $id
            ));

            if (count($db[$collection]) === $beforeCount) {
                sendResponse(['success' => false, 'error' => 'السجل غير موجود'], 404);
            }

            $saveRes = saveUnifiedData($db);
            sendResponse([
                'success' => $saveRes['success'],
                'message' => "تم حذف السجل #{$id} بنجاح"
            ], $saveRes['status']);
            break;

        // 9. إحصائيات لوحة التحكم والصندوق المالي
        case 'dashboard_stats':
            $db = fetchUnifiedData();
            $branch = trim($_GET['branch'] ?? 'ALL');

            $filterByBranch = function (array $list) use ($branch): array {
                if ($branch === '' || $branch === 'ALL') {
                    return $list;
                }
                return array_values(array_filter($list, fn($x) => ($x['branch'] ?? '') === $branch));
            };

            $passengers = $filterByBranch($db['passengers']);
            $cargo      = $filterByBranch($db['cargo']);
            $vouchers   = $filterByBranch($db['vouchers']);
            $drivers    = $filterByBranch($db['drivers']);
            $transit    = $filterByBranch($db['transitVisas']);

            $ticketRev = 0;
            foreach ($passengers as $p) {
                if (($p['payMethod'] ?? '') === 'مدفوع') {
                    $ticketRev += (float)($p['fare'] ?? 0);
                }
            }

            $cargoRev = 0;
            foreach ($cargo as $c) {
                if (($c['paymentStatus'] ?? '') === 'مدفوع') {
                    $cargoRev += (float)($c['grandTotal'] ?? 0);
                }
            }

            $transitRev = 0;
            foreach ($transit as $t) {
                if (($t['paymentStatus'] ?? '') === 'تم الدفع والاصدار') {
                    $transitRev += (float)($t['amount'] ?? 0);
                }
            }

            $driversExp = array_reduce($drivers, fn($s, $d) => $s + (float)($d['totalExpenses'] ?? 0), 0.0);
            $voucherExp = 0.0;
            $voucherRec = 0.0;

            foreach ($vouchers as $v) {
                if (($v['type'] ?? '') === 'صرف') {
                    $voucherExp += (float)($v['amount'] ?? 0);
                } elseif (($v['type'] ?? '') === 'قبض') {
                    $voucherRec += (float)($v['amount'] ?? 0);
                }
            }

            $totalExpenses = $driversExp + $voucherExp;
            $netCashBox = ($ticketRev + $cargoRev + $transitRev + $voucherRec) - $totalExpenses;

            sendResponse([
                'success' => true,
                'branch' => $branch,
                'stats' => [
                    'totalBookings' => count($passengers),
                    'totalCargoInvoices' => count($cargo),
                    'paidTicketsRevenue' => $ticketRev,
                    'paidCargoRevenue' => $cargoRev,
                    'paidTransitRevenue' => $transitRev,
                    'vouchersReceipt' => $voucherRec,
                    'driversExpenses' => $driversExp,
                    'vouchersExpenses' => $voucherExp,
                    'totalExpenses' => $totalExpenses,
                    'netCashBoxBalance' => $netCashBox
                ]
            ]);
            break;

        default:
            sendResponse(['success' => false, 'error' => 'الأمر action غير مدعوم'], 400);
    }
    exit;
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="dark" id="htmlRoot">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title id="pageTitle">شركة وادي بناء للنقل الدولي | لوحة التحكم والنظام الموحد</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        gold: { DEFAULT: '#D4AF37', 400: '#F3E5AB', 500: '#D4AF37', 600: '#AA8C2C', 700: '#806921' },
                        darkbg: '#09090b', cardbg: '#121215', bordergold: '#D4AF3740'
                    },
                    fontFamily: { sans: ['Cairo', 'Tajawal', 'sans-serif'] }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- PDF.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script>
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    </script>
    
    <!-- JsBarcode Library -->
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>

    <style>
        :root { --bg-dark: #09090b; --bg-card: #121215; --gold-primary: #D4AF37; --border-color: #D4AF3740; }
        body { font-family: 'Cairo', 'Tajawal', sans-serif; background-color: var(--bg-dark); color: #f4f4f5; min-height: 100vh; }
        .gold-gradient-text { background: linear-gradient(135deg, #FFF 0%, #D4AF37 50%, #AA8C2C 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .gold-gradient-bg { background: linear-gradient(135deg, #D4AF37 0%, #AA8C2C 100%); }
        .custom-table { width: 100%; border-collapse: collapse; text-align: inherit; font-size: 0.8rem; }
        .custom-table th { background: rgba(255, 255, 255, 0.03); color: var(--gold-primary); padding: 10px; border-bottom: 2px solid var(--border-color); white-space: nowrap; }
        .custom-table td { padding: 10px; border-bottom: 1px solid rgba(255, 255, 255, 0.05); }
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(9, 9, 11, 0.92); backdrop-filter: blur(8px); display: flex; align-items: center; justify-content: center; z-index: 1000; }
        .modal-card { background: var(--bg-card); border: 2px solid var(--gold-primary); border-radius: 16px; padding: 25px; width: 100%; max-width: 850px; box-shadow: 0 15px 35px rgba(212, 175, 55, 0.2); position: relative; max-height: 90vh; overflow-y: auto; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        input[type="date"]::-webkit-calendar-picker-indicator { cursor: pointer; filter: invert(0.8) sepia(1) saturate(5) hue-rotate(5deg); }
        
        html.device-mobile body { padding-bottom: 72px; font-size: 14px; }
        html.device-mobile header { padding: 10px 12px !important; }
        html.device-mobile header h1 { font-size: 0.95rem !important; }
        html.device-mobile header p { display: none !important; }
        html.device-mobile header img { width: 36px !important; height: 36px !important; }
        html.device-mobile nav {
            position: fixed !important; bottom: 0 !important; top: auto !important; left: 0 !important; right: 0 !important; width: 100% !important; z-index: 60 !important;
            border-top: 1px solid rgba(212, 175, 55, 0.45) !important; border-bottom: none !important; background: rgba(18, 18, 21, 0.98) !important;
            box-shadow: 0 -6px 20px rgba(0, 0, 0, 0.7) !important; padding-bottom: env(safe-area-inset-bottom, 4px);
        }
        html.device-mobile nav > div { padding-left: 4px !important; padding-right: 4px !important; }
        html.device-mobile nav .tab-btn {
            display: flex !important; flex-direction: column !important; align-items: center !important; justify-content: center !important;
            min-width: 74px !important; padding: 6px 8px !important; font-size: 10px !important; line-height: 1.25 !important; border-radius: 12px !important; gap: 3px !important; flex-shrink: 0 !important;
        }
        html.device-mobile nav .tab-btn i { margin: 0 !important; font-size: 15px !important; }
        html.device-mobile main { padding: 12px 10px 90px 10px !important; }
        html.device-mobile input, html.device-mobile select, html.device-mobile textarea { font-size: 16px !important; min-height: 44px !important; }
        html.device-mobile button[type="submit"], html.device-mobile .modal-card button { min-height: 44px !important; }
        html.device-mobile .modal-card { width: 96% !important; max-width: 96% !important; padding: 14px !important; border-radius: 18px !important; max-height: 92vh !important; }
        html.device-mobile .custom-table th, html.device-mobile .custom-table td { padding: 8px 6px !important; font-size: 0.75rem !important; }
        
        html.device-desktop nav { position: sticky !important; top: 61px !important; bottom: auto !important; }
        html.device-desktop main { max-width: 1440px !important; }
        
        @media (max-width: 768px) {
            nav {
                position: fixed !important; bottom: 0 !important; top: auto !important; left: 0 !important; right: 0 !important; z-index: 60 !important;
                border-top: 1px solid rgba(212, 175, 55, 0.45) !important; border-bottom: none !important; background: rgba(18, 18, 21, 0.98) !important;
            }
            main { padding-bottom: 90px !important; }
        }

        aside#appSidebar.collapsed { transform: translateX(100%) !important; }
        @media (min-width: 1024px) { aside#appSidebar.collapsed ~ #mainContentWrapper { margin-right: 0 !important; } }
        @media (max-width: 1023px) {
            aside#appSidebar { transform: translateX(100%); }
            aside#appSidebar.mobile-open { transform: translateX(0) !important; }
        }

        .capturing-hide-executor .no-print,
        .capturing-hide-executor .executor-col { display: none !important; }
        @media print {
            @page { size: A4 landscape; margin: 8mm; }
            body { background: white !important; color: black !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            header, nav, aside, .no-print, .executor-col, button, .modal-overlay { display: none !important; }
            .print-only { display: block !important; }
            .modal-overlay.hidden { display: none !important; }
            #manifestModal:not(.hidden), #cargoManifestModal:not(.hidden), #driverAccountModal:not(.hidden) {
                position: absolute !important; top: 0 !important; left: 0 !important; width: 100% !important; height: auto !important; background: white !important; z-index: 99999 !important; padding: 0 !important; margin: 0 !important; display: block !important;
            }
            #manifestModal .modal-card, #cargoManifestModal .modal-card, #driverAccountModal .modal-card {
                border: none !important; box-shadow: none !important; max-width: 100% !important; width: 100% !important; padding: 0 !important; margin: 0 !important; background: white !important; max-height: none !important; overflow: visible !important;
            }
            #manifestPrintArea, #cargoManifestPrintArea, #driverAccountPrintArea {
                display: block !important; width: 100% !important; padding: 5mm !important; margin: 0 !important; background: white !important; color: black !important; page-break-inside: auto;
            }
            table { page-break-inside: auto; width: 100% !important; border-collapse: collapse !important; }
            tr { page-break-inside: avoid !important; page-break-after: auto !important; break-inside: avoid !important; }
        }
    </style>
</head>
<body class="bg-darkbg text-zinc-100 min-h-screen flex flex-col justify-between selection:bg-gold selection:text-black">

    <!-- LOGIN MODAL -->
    <div class="modal-overlay" id="loginOverlay">
        <div class="modal-card" style="max-width: 400px;">
            <div class="text-center mb-4">
                <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-20 h-20 object-cover rounded-full mx-auto border-2 border-gold shadow-lg mb-2" onerror="this.src='https://via.placeholder.com/80?text=Logo'">
                <h2 id="lgTitle" class="text-xl font-black text-gold">تسجيل الدخول للنظام الموحد</h2>
                <p id="lgSub" class="text-zinc-400 text-xs mt-1">أدخل بيانات الحساب المعتمدة للوصول للوحة التحكم</p>
            </div>
            <form onsubmit="handleLogin(event)">
                <div class="mb-4">
                    <label id="lgUserLbl" class="block text-xs font-bold text-zinc-300 mb-2">اسم المستخدم</label>
                    <input type="text" id="loginUser" class="w-full bg-darkbg border border-zinc-700 rounded-xl px-4 py-3 text-sm text-zinc-100 outline-none" required placeholder="اسم المستخدم" value="محمود">
                </div>
                <div class="mb-6">
                    <label id="lgPassLbl" class="block text-xs font-bold text-zinc-300 mb-2">كلمة المرور</label>
                    <input type="password" id="loginPass" class="w-full bg-darkbg border border-zinc-700 rounded-xl px-4 py-3 text-sm text-zinc-100 outline-none" required placeholder="••••••••" value="102030">
                </div>
                <button type="submit" id="lgBtn" class="w-full gold-gradient-bg text-black font-extrabold py-3 rounded-xl shadow-lg transition">دخول النظام</button>
            </form>
        </div>
    </div>

    <!-- CHANGE PASSWORD MODAL -->
    <div class="modal-overlay hidden" id="changePassModal">
        <div class="modal-card" style="max-width: 400px;">
            <div class="flex justify-between items-center border-b border-zinc-800 pb-3 mb-4">
                <h3 class="text-gold font-bold text-sm"><i class="fa-solid fa-key ml-1"></i> تغيير كلمة المرور الخاصة بي</h3>
                <button onclick="closeModal('changePassModal')" class="text-zinc-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form onsubmit="handleUserChangePassword(event)" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-zinc-300 mb-1">كلمة المرور الجديدة</label>
                    <input type="password" id="newPassInput" required class="w-full bg-darkbg border border-gold rounded-xl px-3 py-2 text-xs text-zinc-100 outline-none" placeholder="أدخل كلمة المرور الجديدة">
                </div>
                <button type="submit" class="w-full gold-gradient-bg text-black font-extrabold py-2.5 rounded-xl text-xs shadow">حفظ كلمة المرور</button>
            </form>
        </div>
    </div>

    <!-- PREVIEW TICKET MODAL -->
    <div class="modal-overlay hidden" id="ticketPreviewModal">
        <div class="modal-card" style="max-width: 700px;">
            <div class="flex justify-between items-center border-b border-zinc-800 pb-3 mb-4 no-print">
                <h3 class="text-gold font-bold text-sm"><i class="fa-solid fa-ticket ml-1"></i> <span id="tktPreviewHead">معاينة وتنزيل بوليصة التذكرة</span></h3>
                <button onclick="closeModal('ticketPreviewModal')" class="text-zinc-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <div id="ticketCaptureArea" class="bg-white text-slate-900 p-6 rounded-xl relative shadow-2xl" style="direction: inherit; text-align: inherit;">
                <div class="flex justify-between items-center border-b-2 border-slate-300 pb-3 mb-4">
                    <div class="flex items-center gap-3">
                        <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-14 h-14 object-cover rounded-full border border-amber-500 shadow" onerror="this.src='https://via.placeholder.com/60?text=Logo'">
                        <div>
                            <h2 id="tktCoName" class="text-base font-black text-slate-900 leading-tight">شركة وادي بناء للنقل الدولي</h2>
                            <p id="tktCoSub" class="text-[11px] text-slate-500">بوليصة حجز تذكرة سفر ركاب</p>
                        </div>
                    </div>
                    <div class="text-left flex flex-col items-end">
                        <strong id="imgTicketCode" class="text-lg font-black text-amber-600">#115</strong>
                        <svg id="ticketBarcode" class="w-32 h-10 mt-1"></svg>
                        <p class="text-[11px] text-slate-500 font-bold">Passenger Ticket</p>
                    </div>
                </div>

                <div class="bg-slate-100 p-3 rounded-lg border border-slate-200 text-xs space-y-2 mb-4">
                    <div><strong id="lblPrName">الراكب الرئيسي:</strong> <span id="imgTktName" class="font-bold"></span></div>
                    <div><strong id="lblPrPhone">رقم الهاتف:</strong> <span id="imgTktPhone"></span></div>
                    <div><strong id="lblPrPass">رقم الجواز / الهوية:</strong> <span id="imgTktPassport"></span></div>
                    <div class="pt-1 border-t border-slate-200 flex justify-between flex-wrap gap-2">
                        <div><strong id="lblPrRoute">المسار:</strong> <span id="imgTktRoute"></span></div>
                        <div><strong id="lblPrDate">تاريخ الرحلة:</strong> <span id="imgTktDate" class="text-amber-700 font-bold"></span></div>
                        <div><strong id="lblPrTime">وقت الحضور:</strong> <span id="imgTktTime" class="text-indigo-700 font-bold"></span></div>
                    </div>
                </div>

                <div id="imgTicketExtraBox"></div>
                <div id="imgTicketNotesBox" class="hidden bg-amber-50 p-2.5 rounded-lg border border-amber-200 text-xs mb-4 text-slate-800">
                    <strong class="text-amber-800">ملاحظات:</strong> <span id="imgTktNotes"></span>
                </div>

                <div class="flex justify-between items-center bg-slate-50 p-3 rounded-lg border border-slate-200 text-sm font-black mb-6">
                    <div class="flex items-center gap-2">
                        <span id="lblPrTotal" class="text-indigo-900">إجمالي المبلغ:</span>
                        <span id="imgTktFare" class="text-amber-600 text-base">0 AED</span>
                    </div>
                    <div class="text-xs">
                        <span id="lblPrPayStatus" class="text-slate-500 font-normal ml-1">حالة السداد:</span>
                        <span id="imgTktPayStatus" class="px-2.5 py-1 rounded-md bg-amber-100 text-amber-800 font-bold">مدفوع</span>
                    </div>
                </div>

                <div class="pt-3 border-t border-dashed border-slate-300 text-[10px] text-slate-600 space-y-1">
                    <div id="tktFootNote">* رحلة موفقة وآمنة مع وادي بناء للنقل الدولي. أرقام التواصل بالمكاتب:</div>
                    <div class="grid grid-cols-1 gap-0.5 font-bold text-slate-800">
                        <div>• عجمان (الجرف 2): 0508200749 - 0558675501</div>
                        <div>• بني ياس: 0508200754 - 0558675501</div>
                        <div>• عدن: 0783424999 - 0776363101</div>
                    </div>
                </div>
            </div>
            <div class="mt-5 flex gap-2 flex-wrap no-print">
                <button onclick="downloadTicketImageWithWhatsAppPrompt()" class="flex-1 bg-emerald-600 text-white font-extrabold py-3 rounded-xl text-xs shadow hover:bg-emerald-500 flex items-center justify-center gap-1.5"><i class="fa-brands fa-whatsapp text-base"></i> مشاركة الصورة للواتساب</button>
                <button onclick="sendTripReminderWhatsApp()" class="bg-amber-600 text-black font-extrabold px-3 py-3 rounded-xl text-xs shadow hover:bg-amber-500 flex items-center justify-center gap-1"><i class="fa-solid fa-bell"></i> تذكير بموعد الرحلة</button>
                <button onclick="printThermalReceipt('ticket')" class="bg-sky-600 text-white font-extrabold px-3 py-3 rounded-xl text-xs shadow hover:bg-sky-500 flex items-center justify-center gap-1"><i class="fa-solid fa-receipt"></i> إيصال حراري 80mm</button>
                <button onclick="exportToPDF('ticketCaptureArea', 'WadiBina_Ticket_')" class="bg-red-600 text-white font-extrabold px-4 py-3 rounded-xl text-xs shadow hover:bg-red-500"><i class="fa-solid fa-file-pdf ml-1"></i> PDF</button>
                <button onclick="downloadCapturedImage('ticketCaptureArea', 'WadiBina_Ticket_')" class="gold-gradient-bg text-black font-extrabold px-4 py-3 rounded-xl text-xs shadow"><i class="fa-solid fa-download ml-1"></i> Image</button>
                <button onclick="closeModal('ticketPreviewModal')" class="bg-zinc-800 text-zinc-300 font-bold px-4 py-3 rounded-xl text-xs">إغلاق</button>
            </div>
        </div>
    </div>

    <!-- PREVIEW CARGO MODAL -->
    <div class="modal-overlay hidden" id="cargoPreviewModal">
        <div class="modal-card" style="max-width: 750px;">
            <div class="flex justify-between items-center border-b border-zinc-800 pb-3 mb-4 no-print">
                <h3 class="text-gold font-bold text-sm"><i class="fa-solid fa-boxes-packing ml-1"></i> <span id="cargoPreviewHead">معاينة وتنزيل فاتورة الشحن والأصناف</span></h3>
                <button onclick="closeModal('cargoPreviewModal')" class="text-zinc-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <div id="cargoCaptureArea" class="bg-white text-slate-900 p-6 rounded-xl relative shadow-2xl" style="direction: inherit; text-align: inherit;">
                <div class="flex justify-between items-start border-b-2 border-slate-300 pb-3 mb-4">
                    <div>
                        <strong id="imgCargoCode" class="text-xl font-black text-indigo-700">#126</strong>
                        <p class="text-[11px] text-slate-500 font-bold">Cargo Shipping Invoice</p>
                    </div>
                    <div class="text-left flex items-center gap-3">
                        <div>
                            <h2 id="cargoCoName" class="text-base font-black text-slate-900 leading-tight">شركة وادي بناء للنقل الدولي</h2>
                            <p id="cargoCoSub" class="text-[11px] text-slate-500">فاتورة استلام أمتعة وبضائع</p>
                        </div>
                        <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-12 h-12 object-cover rounded-full border border-amber-500 shadow" onerror="this.src='https://via.placeholder.com/50?text=Logo'">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4 text-xs">
                    <div class="bg-slate-100 p-3 rounded-lg border border-slate-200 space-y-1">
                        <span id="lblSenderInfo" class="text-indigo-800 font-bold block mb-1">بيانات المرسل:</span>
                        <div><strong id="lblSndName">الاسم:</strong> <span id="imgCargoSenderName" class="font-bold text-slate-900"></span></div>
                        <div><strong id="lblSndPhone">رقم الهاتف:</strong> <span id="imgCargoSenderPhone"></span></div>
                        <div><strong id="lblSndAddr">العنوان:</strong> <span id="imgCargoSenderAddress"></span></div>
                    </div>
                    <div class="bg-slate-100 p-3 rounded-lg border border-slate-200 space-y-1">
                        <span id="lblReceiverInfo" class="text-indigo-800 font-bold block mb-1">بيانات المستلم:</span>
                        <div><strong id="lblRcvName">الاسم:</strong> <span id="imgCargoReceiverName" class="font-bold text-slate-900"></span></div>
                        <div><strong id="lblRcvPhone">رقم الهاتف:</strong> <span id="imgCargoReceiverPhone"></span></div>
                        <div><strong id="lblRcvAddr">العنوان:</strong> <span id="imgCargoReceiverAddress"></span></div>
                    </div>
                </div>

                <div class="bg-slate-100 p-3 rounded-lg border border-slate-200 text-xs mb-4 flex justify-between flex-wrap gap-2">
                    <div><strong>الرحلة المرتبطة:</strong> <span id="imgCargoTripInfo" class="font-bold text-indigo-900"></span></div>
                </div>

                <div id="imgCargoNotesBox" class="hidden bg-amber-50 p-2.5 rounded-lg border border-amber-200 text-xs mb-4 text-slate-800">
                    <strong class="text-amber-800">ملاحظات:</strong> <span id="imgCargoNotes"></span>
                </div>
                <table class="w-full border-collapse text-right text-xs mb-4" style="direction: inherit;">
                    <thead>
                        <tr class="bg-slate-200 text-slate-800">
                            <th class="border border-slate-300 p-2 w-12 text-center" id="thNum">م</th>
                            <th class="border border-slate-300 p-2" id="thItem">الصنف</th>
                            <th class="border border-slate-300 p-2 w-20 text-center" id="thQty">العدد</th>
                            <th class="border border-slate-300 p-2 w-32 text-left" id="thTotalItem">الإجمالي النهائي</th>
                        </tr>
                    </thead>
                    <tbody id="imgCargoItemsTableBody"></tbody>
                </table>

                <div class="flex justify-between items-center bg-slate-50 p-3 rounded-lg border border-slate-200 text-sm font-black mb-6">
                    <div class="flex items-center gap-2">
                        <span id="lblGrandTotal" class="text-indigo-900">الإجمالي النهائي:</span>
                        <span id="imgCargoGrandTotal" class="text-amber-600 text-base">0 AED</span>
                    </div>
                    <div class="text-xs">
                        <span id="lblPayStatusInv" class="text-slate-500 font-normal ml-1">حالة السداد:</span>
                        <span id="imgCargoPayStatus" class="px-2.5 py-1 rounded-md bg-indigo-100 text-indigo-800 font-bold">مدفوع</span>
                    </div>
                </div>

                <div class="pt-3 border-t border-dashed border-slate-300 text-[10px] text-slate-600 space-y-1">
                    <div id="cargoFootNote">* شكراً لاختياركم وادي بناء لشحن أمتعتكم. أرقام التواصل بالمكاتب:</div>
                    <div class="grid grid-cols-1 gap-0.5 font-bold text-slate-800">
                        <div>• عجمان (الجرف 2): 0508200749 - 0558675501</div>
                        <div>• بني ياس: 0508200754 - 0558675501</div>
                        <div>• عدن: 0783424999 - 0776363101</div>
                    </div>
                </div>
            </div>
            <div class="mt-5 flex gap-2 flex-wrap no-print">
                <button onclick="downloadCargoImageWithWhatsAppPrompt()" class="flex-1 bg-emerald-600 text-white font-extrabold py-3 rounded-xl text-xs shadow hover:bg-emerald-500 flex items-center justify-center gap-1.5"><i class="fa-brands fa-whatsapp text-base"></i> مشاركة الصورة للواتساب</button>
                <button onclick="sendCargoReceiverWhatsApp()" class="bg-teal-600 text-white font-extrabold px-3 py-3 rounded-xl text-xs shadow hover:bg-teal-500 flex items-center justify-center gap-1"><i class="fa-brands fa-whatsapp"></i> إشعار المستلم</button>
                <button onclick="printThermalReceipt('cargo')" class="bg-sky-600 text-white font-extrabold px-3 py-3 rounded-xl text-xs shadow hover:bg-sky-500 flex items-center justify-center gap-1"><i class="fa-solid fa-receipt"></i> إيصال حراري 80mm</button>
                <button onclick="exportToPDF('cargoCaptureArea', 'WadiBina_Cargo_')" class="bg-red-600 text-white font-extrabold px-4 py-3 rounded-xl text-xs shadow hover:bg-red-500"><i class="fa-solid fa-file-pdf ml-1"></i> PDF</button>
                <button onclick="downloadCapturedImage('cargoCaptureArea', 'WadiBina_CargoInvoice_')" class="gold-gradient-bg text-black font-extrabold px-4 py-3 rounded-xl text-xs shadow"><i class="fa-solid fa-download ml-1"></i> Image</button>
                <button onclick="closeModal('cargoPreviewModal')" class="bg-zinc-800 text-zinc-300 font-bold px-4 py-3 rounded-xl text-xs">إغلاق</button>
            </div>
        </div>
    </div>

    <!-- PREVIEW DEBT INVOICE MODAL -->
    <div class="modal-overlay hidden" id="debtInvPreviewModal">
        <div class="modal-card" style="max-width: 700px;">
            <div class="flex justify-between items-center border-b border-zinc-800 pb-3 mb-4 no-print">
                <h3 class="text-gold font-bold text-sm"><i class="fa-solid fa-file-invoice-dollar ml-1"></i> <span id="debtPreviewHead">معاينة وتنزيل فاتورة الحساب الآجل</span></h3>
                <button onclick="closeModal('debtInvPreviewModal')" class="text-zinc-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <div id="debtInvCaptureArea" class="bg-white text-slate-900 p-6 rounded-xl relative shadow-2xl" style="direction: inherit; text-align: inherit;">
                <div class="flex justify-between items-center border-b-2 border-slate-300 pb-3 mb-4">
                    <div class="flex items-center gap-3">
                        <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-14 h-14 object-cover rounded-full border border-amber-500 shadow" onerror="this.src='https://via.placeholder.com/60?text=Logo'">
                        <div>
                            <h2 class="text-base font-black text-slate-900 leading-tight">شركة وادي بناء للنقل الدولي</h2>
                            <p class="text-[11px] text-slate-500 font-bold">فاتورة حسابات وآجال مالية</p>
                        </div>
                    </div>
                    <div class="text-left">
                        <strong id="imgDebtInvCode" class="text-lg font-black text-amber-600">#1</strong>
                        <p class="text-[11px] text-slate-500 font-bold">Deferred Invoice</p>
                    </div>
                </div>

                <div class="bg-slate-100 p-3 rounded-lg border border-slate-200 text-xs space-y-1 mb-4">
                    <div><strong id="lblDebtCust">اسم العميل:</strong> <span id="imgDebtName" class="font-bold text-slate-900"></span></div>
                    <div><strong id="lblDebtPhone">رقم الهاتف:</strong> <span id="imgDebtPhone"></span></div>
                    <div><strong id="lblDebtAddr">العنوان:</strong> <span id="imgDebtAddress"></span></div>
                    <div><strong id="lblDebtDate">تاريخ الفاتورة:</strong> <span id="imgDebtDate"></span></div>
                </div>

                <div class="space-y-1 text-xs mb-4">
                    <div><strong id="lblDebtSub">المجموع الكلي:</strong> <span id="imgDebtSubTotal"></span> AED</div>
                    <div><strong id="lblDebtPaid">المبلغ المدفوع:</strong> <span id="imgDebtPaid" class="text-emerald-700 font-bold"></span> AED</div>
                </div>

                <div class="flex justify-between items-center bg-slate-50 p-3 rounded-lg border border-slate-200 text-sm font-black mb-6">
                    <div class="flex items-center gap-2">
                        <span id="lblDebtRem" class="text-indigo-900">المبلغ المتبقي:</span>
                        <span id="imgDebtNetTotal" class="text-amber-600 text-base">0 AED</span>
                    </div>
                    <div class="text-xs">
                        <span class="text-slate-500 font-normal ml-1">الحالة:</span>
                        <span id="lblDebtStatusBadge" class="px-2.5 py-1 rounded-md bg-amber-100 text-amber-800 font-bold">حساب آجل</span>
                    </div>
                </div>

                <div class="pt-3 border-t border-dashed border-slate-300 text-[10px] text-slate-600 space-y-1">
                    <div>* تعتبر هذه الفاتورة سند مطالبي رسمي للحسابات الآجلة.</div>
                </div>
            </div>
            <div class="mt-5 flex gap-2 flex-wrap no-print">
                <button onclick="exportToPDF('debtInvCaptureArea', 'WadiBina_DebtInv_')" class="flex-1 bg-red-600 text-white font-extrabold py-3 rounded-xl text-xs shadow hover:bg-red-500"><i class="fa-solid fa-file-pdf ml-1"></i> PDF</button>
                <button onclick="downloadCapturedImage('debtInvCaptureArea', 'WadiBina_DebtInvoice_')" class="flex-1 gold-gradient-bg text-black font-extrabold py-3 rounded-xl text-xs shadow"><i class="fa-solid fa-download ml-1"></i> Image</button>
                <button onclick="closeModal('debtInvPreviewModal')" class="bg-zinc-800 text-zinc-300 font-bold px-4 py-3 rounded-xl text-xs">إغلاق</button>
            </div>
        </div>
    </div>

    <!-- DRIVER ACCOUNT PREVIEW / PRINT MODAL -->
    <div class="modal-overlay hidden" id="driverAccountModal">
        <div class="modal-card" style="max-width: 850px;">
            <div class="flex justify-between items-center border-b border-zinc-800 pb-3 mb-4 no-print">
                <h3 class="text-gold font-bold text-sm"><i class="fa-solid fa-file-invoice-dollar ml-1"></i> جدول حساب الرحلة وتسوية السائق (ذهاب وعودة)</h3>
                <div class="flex gap-2">
                    <button onclick="window.print()" class="bg-amber-600 text-black font-bold px-3 py-1.5 rounded-xl text-xs"><i class="fa-solid fa-print ml-1"></i> طباعة</button>
                    <button onclick="exportToPDF('driverAccountPrintArea', 'WadiBina_DriverAccount_')" class="bg-red-600 text-white font-bold px-3 py-1.5 rounded-xl text-xs"><i class="fa-solid fa-file-pdf ml-1"></i> PDF (A4 أفقي)</button>
                    <button onclick="downloadCapturedImage('driverAccountPrintArea', 'WadiBina_DriverAccount_')" class="bg-emerald-600 text-white font-bold px-3 py-1.5 rounded-xl text-xs"><i class="fa-solid fa-image ml-1"></i> حفظ كصورة</button>
                    <button onclick="closeModal('driverAccountModal')" class="text-zinc-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                </div>
            </div>

            <div id="driverAccountPrintArea" class="bg-white text-slate-900 p-6 rounded-xl relative shadow-2xl" style="direction: rtl; text-align: right;">
                <div class="flex justify-between items-center border-b-2 border-slate-800 pb-3 mb-4">
                    <div class="flex items-center gap-3">
                        <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-14 h-14 object-cover rounded-full border border-amber-500 shadow" onerror="this.src='https://via.placeholder.com/60?text=Logo'">
                        <div>
                            <h2 class="text-base font-black text-slate-900 leading-tight">شركة وادي بناء للنقل الدولي</h2>
                            <p class="text-[11px] text-slate-600 font-bold">جدول حساب الرحلة (الروحة والرجعة) وتصفيات السائقين</p>
                        </div>
                    </div>
                    <div class="text-left text-xs space-y-1">
                        <div>رقم الباص: <strong id="prDriverBus" class="text-amber-700"></strong></div>
                        <div>اسم السائق: <strong id="prDriverName" class="text-slate-900"></strong></div>
                        <div>تاريخ الرحلة: <strong id="prDriverDate" class="text-indigo-700"></strong></div>
                    </div>
                </div>

                <table class="w-full border-collapse text-right text-xs mb-4" style="direction: inherit;">
                    <thead>
                        <tr class="bg-slate-200 text-slate-800">
                            <th class="border border-slate-300 p-2">الوصف والمصروفات</th>
                            <th class="border border-slate-300 p-2 w-28 text-center">الروحة</th>
                            <th class="border border-slate-300 p-2 w-28 text-center">الرجعة</th>
                            <th class="border border-slate-300 p-2">ملاحظات</th>
                        </tr>
                    </thead>
                    <tbody id="prDriverItemsTableBody"></tbody>
                    <tfoot>
                        <tr class="bg-slate-100 font-black text-slate-900 border-t-2 border-slate-400">
                            <td class="border border-slate-300 p-2 text-left">إجمالي المبالغ:</td>
                            <td id="prTotalRoha" class="border border-slate-300 p-2 text-center text-indigo-700">0</td>
                            <td id="prTotalRajah" class="border border-slate-300 p-2 text-center text-emerald-700">0</td>
                            <td class="border border-slate-300 p-2"></td>
                        </tr>
                    </tfoot>
                </table>

                <div class="bg-slate-100 p-4 rounded-xl border border-slate-300 space-y-2 text-xs mb-6">
                    <h4 class="font-black text-slate-800 border-b border-slate-300 pb-1 mb-2">تسوية حساب السائق وتكاليف الرحلة</h4>
                    <div class="flex justify-between"><span>إجمالي مصروفات الرحلة (روحة + رجعة):</span> <strong id="prDriverTotalExp" class="text-red-700">0</strong></div>
                    <div class="flex justify-between"><span>حساب السائق للرحلة:</span> <strong id="prDriverTripDue" class="text-indigo-700">0</strong></div>
                    <div class="flex justify-between"><span>متبقي حساب / سلفيات:</span> <strong id="prDriverRemaining" class="text-amber-700">0</strong></div>
                    <div class="flex justify-between text-sm font-black pt-2 border-t border-slate-300 text-emerald-700">
                        <span>باقي حساب السائق الصافي:</span> <strong id="prDriverNetDue">0 AED</strong>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-6 pt-4 border-t border-dashed border-slate-400 text-xs font-bold text-center">
                    <div>
                        <p class="mb-8">توقيع الحسابات</p>
                        <div class="border-b border-slate-400 w-40 mx-auto"></div>
                    </div>
                    <div>
                        <p class="mb-8">توقيع الإدارة</p>
                        <div class="border-b border-slate-400 w-40 mx-auto"></div>
                    </div>
                </div>
            </div>
            <div class="mt-5 flex gap-2 no-print">
                <button onclick="closeModal('driverAccountModal')" class="bg-zinc-800 text-zinc-300 font-bold px-4 py-2.5 rounded-xl text-xs w-full">إغلاق</button>
            </div>
        </div>
    </div>

    <!-- MANIFEST MODAL (PASSENGERS) -->
    <div class="modal-overlay hidden" id="manifestModal">
        <div class="modal-card" style="max-width: 950px;">
            <div class="flex justify-between items-center border-b border-zinc-800 pb-3 mb-4 no-print">
                <div class="flex items-center gap-3">
                    <h3 class="text-gold font-bold text-sm"><i class="fa-solid fa-file-lines ml-1"></i> <span id="manPTitle">كشف رحلة ركاب حسب تاريخ الرحلة</span></h3>
                </div>
                <div class="flex gap-2 items-center flex-wrap">
                    <button onclick="printManifestPassenger('driver')" class="bg-amber-600 text-black font-bold px-3 py-1.5 rounded-xl text-xs shadow"><i class="fa-solid fa-id-card ml-1"></i> طباعة للسائق (بدون أسعار)</button>
                    <button onclick="printManifestPassenger('management')" class="bg-gold text-black font-bold px-3 py-1.5 rounded-xl text-xs shadow"><i class="fa-solid fa-chart-line ml-1"></i> طباعة للإدارة (بالأسعار)</button>
                    <button onclick="exportMultiPagePDF('manifestPrintArea', 'WadiBina_Manifest_')" class="bg-red-600 text-white font-bold px-3 py-1.5 rounded-xl text-xs"><i class="fa-solid fa-file-pdf ml-1"></i> PDF (A4 أفقي)</button>
                    <button onclick="downloadCapturedImage('manifestPrintArea', 'WadiBina_Manifest_')" class="bg-emerald-600 text-white font-bold px-3 py-1.5 rounded-xl text-xs"><i class="fa-solid fa-image ml-1"></i> حفظ كصورة</button>
                    <button onclick="closeModal('manifestModal')" class="text-zinc-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                </div>
            </div>

            <div class="bg-darkbg p-3 rounded-xl border border-gold mb-4 flex items-center justify-between gap-3 no-print">
                <label class="text-xs font-bold text-gold flex items-center gap-2"><i class="fa-solid fa-calendar-days"></i> حدد تاريخ الرحلة المطلوب للمانفيستو:</label>
                <input type="date" id="manifestFilterDate" onchange="renderPassengerManifestTable()" class="bg-zinc-900 border border-gold text-gold text-xs px-3 py-2 rounded-xl outline-none font-bold">
            </div>

            <div id="manifestPrintArea" class="bg-white text-slate-900 p-6 rounded-xl relative shadow-2xl" style="direction: inherit; text-align: inherit;">
                <div class="flex justify-between items-center border-b-2 border-slate-800 pb-3 mb-4">
                    <div class="flex items-center gap-3">
                        <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-14 h-14 object-cover rounded-full border border-amber-500 shadow" onerror="this.src='https://via.placeholder.com/60?text=Logo'">
                        <div>
                            <h2 class="text-base font-black text-slate-900 leading-tight">شركة وادي بناء للنقل الدولي</h2>
                            <p id="manifestTypeSubtitle" class="text-[11px] text-slate-600 font-bold">كشف ركاب الرحلة الرسمي (Passenger Manifest)</p>
                        </div>
                    </div>
                    <div class="text-left text-xs space-y-0.5">
                        <div>تاريخ الرحلة: <strong id="manifestActiveDateBadge" class="text-amber-700"></strong></div>
                        <div>تاريخ الإصدار: <span id="manifestIssueDate"></span></div>
                    </div>
                </div>
                <div class="mb-4 bg-slate-100 p-3 rounded-lg border border-slate-200 flex justify-between text-xs font-bold">
                    <span>إجمالي الحجوزات: <span id="manifestTotalBookings" class="text-indigo-700">0</span></span>
                    <span>إجمالي الركاب: <span id="manifestTotalPassengers" class="text-emerald-700">0</span></span>
                </div>
                <table class="w-full border-collapse text-right text-xs" style="direction: inherit;">
                    <thead>
                        <tr class="bg-slate-200 text-slate-800">
                            <th class="border border-slate-300 p-2">م</th>
                            <th class="border border-slate-300 p-2">رقم التذكرة</th>
                            <th class="border border-slate-300 p-2">اسم المسافر</th>
                            <th class="border border-slate-300 p-2">صفة الراكب</th>
                            <th class="border border-slate-300 p-2">الهاتف / الراكب الأساسي</th>
                            <th class="border border-slate-300 p-2">الجواز</th>
                            <th class="border border-slate-300 p-2">المسار</th>
                            <th class="border border-slate-300 p-2 man-price-col">السعر</th>
                            <th class="border border-slate-300 p-2">حالة السداد</th>
                        </tr>
                    </thead>
                    <tbody id="manifestTableBody"></tbody>
                </table>
            </div>
            <div class="mt-5 flex gap-3 no-print">
                <button onclick="exportMultiPagePDF('manifestPrintArea', 'WadiBina_Manifest_')" class="flex-1 bg-red-600 text-white font-extrabold py-3 rounded-xl text-xs shadow">PDF (تصدير كامل)</button>
                <button onclick="closeModal('manifestModal')" class="bg-zinc-800 text-zinc-300 font-bold px-4 py-3 rounded-xl text-xs">إغلاق</button>
            </div>
        </div>
    </div>

    <!-- CARGO MANIFEST MODAL -->
    <div class="modal-overlay hidden" id="cargoManifestModal">
        <div class="modal-card" style="max-width: 1280px;">
            <div class="flex justify-between items-center border-b border-zinc-800 pb-3 mb-4 no-print">
                <h3 class="text-gold font-bold text-sm"><i class="fa-solid fa-file-lines ml-1"></i> <span id="manCTitle">كشف مانفيستو فواتير الشحن حسب تاريخ الرحلة (A4 أفقي)</span></h3>
                <div class="flex gap-2 items-center flex-wrap">
                    <button onclick="printManifestCargo('driver')" class="bg-amber-600 text-black font-bold px-3 py-1.5 rounded-xl text-xs shadow"><i class="fa-solid fa-id-card ml-1"></i> طباعة للسائق (بدون أسعار)</button>
                    <button onclick="printManifestCargo('management')" class="bg-gold text-black font-bold px-3 py-1.5 rounded-xl text-xs shadow"><i class="fa-solid fa-chart-line ml-1"></i> طباعة للإدارة (بالأسعار)</button>
                    <button onclick="exportMultiPagePDF('cargoManifestPrintArea', 'WadiBina_CargoManifest_')" class="bg-red-600 text-white font-bold px-3 py-1.5 rounded-xl text-xs"><i class="fa-solid fa-file-pdf ml-1"></i> PDF (A4 أفقي)</button>
                    <button onclick="downloadCapturedImage('cargoManifestPrintArea', 'WadiBina_CargoManifest_')" class="bg-emerald-600 text-white font-bold px-3 py-1.5 rounded-xl text-xs"><i class="fa-solid fa-image ml-1"></i> حفظ كصورة</button>
                    <button onclick="closeModal('cargoManifestModal')" class="text-zinc-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                </div>
            </div>

            <div class="bg-darkbg p-3 rounded-xl border border-gold mb-4 flex items-center justify-between gap-3 no-print">
                <label class="text-xs font-bold text-gold flex items-center gap-2"><i class="fa-solid fa-calendar-days"></i> حدد تاريخ فواتير الشحن المطلوب:</label>
                <input type="date" id="cargoManifestFilterDate" onchange="renderCargoManifestTable()" class="bg-zinc-900 border border-gold text-gold text-xs px-3 py-2 rounded-xl outline-none font-bold">
            </div>

            <div id="cargoManifestPrintArea" class="bg-white text-slate-900 p-6 rounded-xl relative shadow-2xl" style="direction: inherit; text-align: inherit;">
                <div class="flex justify-between items-center border-b-2 border-slate-800 pb-3 mb-4">
                    <div class="flex items-center gap-3">
                        <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-14 h-14 object-cover rounded-full border border-amber-500 shadow" onerror="this.src='https://via.placeholder.com/60?text=Logo'">
                        <div>
                            <h2 class="text-base font-black text-slate-900 leading-tight">شركة وادي بناء للنقل الدولي</h2>
                            <p id="cargoManifestTypeSubtitle" class="text-[11px] text-slate-600 font-bold">كشف مانفيستو الشحن الرسمي (Cargo Manifest)</p>
                        </div>
                    </div>
                    <div class="text-left text-xs space-y-0.5">
                        <div>تاريخ الشحن: <strong id="cargoManifestActiveDateBadge" class="text-amber-700"></strong></div>
                        <div>تاريخ الإصدار: <span id="cargoManifestIssueDate"></span></div>
                    </div>
                </div>
                <div class="mb-4 bg-slate-100 p-3 rounded-lg border border-slate-200 flex justify-between text-xs font-bold">
                    <span>إجمالي الفواتير: <span id="cargoManifestTotalInvoices" class="text-indigo-700">0</span></span>
                    <span id="cargoManifestRevBox">إجمالي الإيرادات: <span id="cargoManifestTotalRevenue" class="text-emerald-700">0 AED</span></span>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full border-collapse text-right text-xs" style="direction: inherit;">
                    <thead>
                        <tr class="bg-slate-200 text-slate-800">
                            <th class="border border-slate-300 p-2 text-center">م</th>
                            <th class="border border-slate-300 p-2">رقم الشحنة</th>
                            <th class="border border-slate-300 p-2">اسم المرسل</th>
                            <th class="border border-slate-300 p-2">رقم هاتف المرسل</th>
                            <th class="border border-slate-300 p-2">اسم المستلم</th>
                            <th class="border border-slate-300 p-2">رقم هاتف المستلم</th>
                            <th class="border border-slate-300 p-2">عنوان المستلم</th>
                            <th class="border border-slate-300 p-2">وصف الأصناف وعددها</th>
                            <th class="border border-slate-300 p-2 cargo-price-col">السعر</th>
                            <th class="border border-slate-300 p-2">مكان الدفع</th>
                        </tr>
                    </thead>
                    <tbody id="cargoManifestTableBody"></tbody>
                </table>
                </div>
            </div>
            <div class="mt-5 flex gap-3 no-print">
                <button onclick="exportMultiPagePDF('cargoManifestPrintArea', 'WadiBina_CargoManifest_')" class="flex-1 bg-red-600 text-white font-extrabold py-3 rounded-xl text-xs shadow">PDF (تصدير كامل)</button>
                <button onclick="closeModal('cargoManifestModal')" class="bg-zinc-800 text-zinc-300 font-bold px-4 py-3 rounded-xl text-xs">إغلاق</button>
            </div>
        </div>
    </div>

    <!-- TRIP DETAILS VIEW MODAL (BRANCHING: TICKETS & CARGO + FINANCE ADD FOR DEPARTED TRIPS) -->
    <div class="modal-overlay hidden" id="tripDetailsModal">
        <div class="modal-card" style="max-width: 1080px;">
            <div class="flex justify-between items-center border-b border-zinc-800 pb-3 mb-4">
                <div>
                    <h3 class="text-gold font-extrabold text-sm flex items-center gap-2">
                        <i class="fa-solid fa-bus text-gold"></i>
                        <span id="tripDetailsModalTitle">عرض تفاصيل الرحلة</span>
                    </h3>
                    <p id="tripDetailsModalSub" class="text-[11px] text-zinc-400 mt-0.5"></p>
                </div>
                <button onclick="closeModal('tripDetailsModal')" class="text-zinc-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>

            <!-- أزرار إضافة تذكرة أو فاتورة لرحلة غادرت (متاحة حصرياً في الإدارة المالية) -->
            <div id="departedTripFinanceAddBar" class="hidden flex flex-wrap gap-2 mb-4 bg-zinc-900/90 p-3 rounded-xl border border-gold/50 items-center justify-between">
                <span class="text-xs font-bold text-gold"><i class="fa-solid fa-shield-halved ml-1"></i> إجراءات الإدارة المالية للرحلة المغادرة:</span>
                <div class="flex gap-2 flex-wrap">
                    <button type="button" onclick="openAddTicketForDepartedTrip()" class="bg-emerald-600 hover:bg-emerald-500 text-white px-3 py-1.5 rounded-lg text-xs font-extrabold shadow">
                        <i class="fa-solid fa-plus ml-1"></i> إضافة تذكرة للرحلة المغادرة
                    </button>
                    <button type="button" onclick="openAddCargoForDepartedTrip()" class="bg-indigo-600 hover:bg-indigo-500 text-white px-3 py-1.5 rounded-lg text-xs font-extrabold shadow">
                        <i class="fa-solid fa-plus ml-1"></i> إضافة فاتورة شحن للرحلة المغادرة
                    </button>
                </div>
            </div>

            <!-- خياران متفرعان: الأول عرض التذاكر والثاني عرض فواتير الشحن -->
            <div class="grid grid-cols-2 gap-3 mb-4">
                <button type="button" id="btnTripSubTickets" onclick="switchTripDetailsBranch('tickets')" class="py-3 px-4 rounded-xl text-xs font-extrabold flex items-center justify-center gap-2 transition gold-gradient-bg text-black shadow">
                    <i class="fa-solid fa-ticket text-base"></i>
                    <span>1. عرض التذاكر (<span id="tripBranchTktCount">0</span>)</span>
                </button>
                <button type="button" id="btnTripSubCargo" onclick="switchTripDetailsBranch('cargo')" class="py-3 px-4 rounded-xl text-xs font-extrabold flex items-center justify-center gap-2 transition bg-zinc-800 text-zinc-300 hover:text-gold border border-zinc-700">
                    <i class="fa-solid fa-boxes-packing text-base"></i>
                    <span>2. عرض فواتير الشحن (<span id="tripBranchCargoCount">0</span>)</span>
                </button>
            </div>

            <!-- شريط ملخص مالي يظهر فقط في وضع الإدارة المالية -->
            <div id="tripFinancialSummaryBar" class="hidden grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4 bg-darkbg p-3.5 rounded-xl border border-gold/50 text-xs">
                <div class="flex justify-between sm:block">
                    <span class="text-zinc-400 block">إجمالي مبالغ التذاكر:</span>
                    <strong id="tripFinTktTotal" class="text-gold font-black text-sm">0 AED</strong>
                </div>
                <div class="flex justify-between sm:block">
                    <span class="text-zinc-400 block">إجمالي فواتير الشحن:</span>
                    <strong id="tripFinCargoTotal" class="text-indigo-400 font-black text-sm">0 AED</strong>
                </div>
                <div class="flex justify-between sm:block">
                    <span class="text-zinc-400 block">إجمالي إيرادات الرحلة (المدفوع / الكلي):</span>
                    <strong id="tripFinGrandTotal" class="text-emerald-400 font-black text-sm">0 AED</strong>
                </div>
            </div>

            <!-- الفرع الأول: جدول التذاكر -->
            <div id="tripBranchTicketsContainer" class="overflow-x-auto bg-darkbg rounded-xl border border-zinc-800">
                <table class="custom-table" id="tripBranchTicketsTable">
                    <thead id="tripBranchTicketsHead"></thead>
                    <tbody id="tripBranchTicketsBody"></tbody>
                </table>
            </div>

            <!-- الفرع الثاني: جدول فواتير الشحن -->
            <div id="tripBranchCargoContainer" class="hidden overflow-x-auto bg-darkbg rounded-xl border border-zinc-800">
                <table class="custom-table" id="tripBranchCargoTable">
                    <thead id="tripBranchCargoHead"></thead>
                    <tbody id="tripBranchCargoBody"></tbody>
                </table>
            </div>

            <div class="mt-4 flex justify-end">
                <button onclick="closeModal('tripDetailsModal')" class="bg-zinc-800 text-zinc-300 font-bold px-5 py-2.5 rounded-xl text-xs hover:bg-zinc-700">إغلاق</button>
            </div>
        </div>
    </div>

    <!-- HEADER -->
    <header class="bg-cardbg border-b border-bordergold px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-50 backdrop-blur-md bg-opacity-95 shadow-lg">
        <div class="flex items-center gap-3">
            <button onclick="toggleSidebar()" title="إظهار / إخفاء القائمة الجانبية" class="bg-zinc-800 text-gold border border-gold/40 w-10 h-10 rounded-xl flex items-center justify-center hover:bg-gold/20 transition text-base">
                <i class="fa-solid fa-bars"></i>
            </button>
            <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-11 h-11 object-cover rounded-full border border-gold shadow" onerror="this.src='https://via.placeholder.com/44?text=Logo'">
            <div>
                <h1 id="headTitle" class="text-base sm:text-lg font-black gold-gradient-text leading-tight">شركة وادي بناء للنقل الدولي</h1>
                <p id="headSub" class="text-[11px] text-zinc-400">النظام الموحد الشامل (Firebase v13.2.0)</p>
            </div>
        </div>
    </header>

    <!-- SIDEBAR NAVIGATION & MAIN WRAPPER -->
    <div class="flex-grow flex relative">
        <div id="sidebarOverlay" onclick="toggleSidebar()" class="fixed inset-0 bg-black/70 z-40 hidden transition-opacity"></div>

        <!-- Collapsible Side Navigation Bar -->
        <aside id="appSidebar" class="w-64 bg-cardbg border-l border-bordergold flex-shrink-0 flex flex-col transition-all duration-300 z-50 fixed right-0 top-[61px] bottom-0 overflow-y-auto transform translate-x-0 shadow-2xl">
            <div class="p-4 border-b border-zinc-800 flex items-center justify-between">
                <span class="text-xs font-black text-gold flex items-center gap-2"><i class="fa-solid fa-bars-staggered"></i> أقسام النظام</span>
                <button onclick="toggleSidebar()" class="text-zinc-400 hover:text-white p-1 rounded-lg bg-zinc-800/60"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="p-3 space-y-1.5 flex-grow">
                <button onclick="switchTab('dashboard'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-dashboard" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition gold-gradient-bg text-black shadow text-right">
                    <i class="fa-solid fa-chart-pie text-base w-5 text-center"></i> <span>لوحة التحكم</span>
                </button>
                <button onclick="switchTab('drivers'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-drivers" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 hidden text-right">
                    <i class="fa-solid fa-id-card-clip text-base w-5 text-center"></i> <span>حسابات السائقين</span>
                </button>
                <button onclick="switchTab('trips'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-trips" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 text-right">
                    <i class="fa-solid fa-bus text-base w-5 text-center"></i> <span>إدارة الرحلات</span>
                </button>
                <button onclick="switchTab('passengers'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-passengers" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 text-right">
                    <i class="fa-solid fa-ticket text-base w-5 text-center"></i> <span>التذاكر والركاب</span>
                </button>
                <button onclick="switchTab('cargo'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-cargo" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 text-right">
                    <i class="fa-solid fa-boxes-packing text-base w-5 text-center"></i> <span>فواتير الشحن</span>
                </button>
                <button onclick="switchTab('transit'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-transit" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 text-right">
                    <i class="fa-solid fa-passport text-base w-5 text-center"></i> <span>تأشيرات العبور</span>
                </button>
                <button onclick="switchTab('salaries'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-salaries" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 hidden text-right">
                    <i class="fa-solid fa-money-check-dollar text-base w-5 text-center"></i> <span>إدارة الرواتب والموظفين</span>
                </button>
                <button onclick="switchTab('financials'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-financials" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 hidden text-right">
                    <i class="fa-solid fa-calculator text-base w-5 text-center"></i> <span>الإدارة المالية</span>
                </button>
                <button onclick="switchTab('users'); if(window.innerWidth < 1024) toggleSidebar();" id="tab-users" class="tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 hidden text-right">
                    <i class="fa-solid fa-users-gear text-base w-5 text-center"></i> <span>إدارة المستخدمين</span>
                </button>
            </div>
            <!-- مفاتيح التحكم والنسخ الاحتياطي أسفل القائمة الجانبية -->
            <div class="p-3 border-t border-zinc-800 space-y-2 bg-zinc-950/50">
                <div class="text-[11px] font-bold text-gold px-1 flex items-center gap-1.5">
                    <i class="fa-solid fa-user-shield"></i>
                    <span id="userInfoBadge" class="truncate"></span>
                </div>

                <div class="grid grid-cols-2 gap-1.5">
                    <button onclick="openChangePasswordModal()" class="bg-zinc-800 text-amber-400 border border-amber-500/30 px-2.5 py-2 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 hover:bg-zinc-700 transition">
                        <i class="fa-solid fa-key"></i> <span id="btnChangePass">كلمة المرور</span>
                    </button>
                    <button onclick="toggleDeviceLayoutMode()" id="deviceModeBtn" title="تبديل تلقائي/يدوي بين وضع الأندرويد والديسك توب" class="bg-zinc-800 text-emerald-400 border border-emerald-500/30 px-2.5 py-2 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 hover:bg-zinc-700 transition">
                        <i class="fa-solid fa-mobile-screen"></i> <span id="deviceModeLabel">وضع الهاتف</span>
                    </button>
                </div>

                <button onclick="toggleLanguage()" id="langToggleBtn" class="w-full bg-gold/20 text-gold border border-gold/40 px-3 py-2 rounded-xl text-xs font-extrabold hover:bg-gold/30 flex items-center justify-center gap-1.5 transition">
                    <i class="fa-solid fa-globe"></i> English
                </button>

                <div class="pt-1 border-t border-zinc-800/80 space-y-1.5">
                    <div class="grid grid-cols-2 gap-1.5">
                        <button onclick="exportBackupJSON()" class="bg-zinc-800 text-gold border border-zinc-700 px-2 py-2 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 hover:border-gold transition">
                            <i class="fa-solid fa-download"></i> <span id="btnBackup">نسخة JSON</span>
                        </button>
                        <button onclick="exportSystemBackupPDF()" class="bg-red-600 text-white border border-red-500 px-2 py-2 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 hover:bg-red-500 transition">
                            <i class="fa-solid fa-file-pdf"></i> <span id="btnBackupPDF">نسخة PDF</span>
                        </button>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5">
                        <label class="bg-zinc-800 text-zinc-200 border border-zinc-700 px-2 py-2 rounded-xl text-[11px] font-bold cursor-pointer flex items-center justify-center gap-1 hover:border-gold transition text-center">
                            <i class="fa-solid fa-upload"></i> <span id="btnRestore">استرجاع JSON</span>
                            <input type="file" accept=".json" onchange="importBackupJSON(event)" class="hidden">
                        </label>
                        <label class="bg-red-950/60 text-red-400 border border-red-700 px-2 py-2 rounded-xl text-[11px] font-bold cursor-pointer flex items-center justify-center gap-1 hover:bg-red-900 hover:text-white transition text-center">
                            <i class="fa-solid fa-file-pdf"></i> <span id="btnRestorePDF">استعادة PDF</span>
                            <input type="file" accept=".pdf" onchange="importBackupPDF(event)" class="hidden">
                        </label>
                    </div>
                </div>

                <button onclick="handleLogout()" id="btnLogout" class="w-full bg-red-600/20 text-red-400 border border-red-600/30 px-3 py-2 rounded-xl text-xs font-extrabold hover:bg-red-600 hover:text-white transition flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-right-from-bracket"></i> تسجيل الخروج
                </button>

                <div class="text-[10px] text-zinc-500 text-center pt-1">
                    شركة وادي بناء للنقل الدولي © 2026
                </div>
            </div>
        </aside>

        <!-- MAIN CONTENT CONTAINER WITH MARGIN FOR SIDEBAR -->
        <div id="mainContentWrapper" class="flex-grow flex flex-col mr-0 lg:mr-64 transition-all duration-300 min-w-0">

    <!-- MAIN CONTAINER -->
    <main class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-6 flex-grow w-full pb-24">

        <!-- تقرير النسخة الاحتياطية PDF -->
        <div id="systemReportPrintArea" class="hidden bg-white text-slate-900 p-8 rounded-xl shadow-2xl" style="direction: rtl; text-align: right; width: 210mm;">
            <div class="flex justify-between items-center border-b-2 border-amber-600 pb-4 mb-6">
                <div class="flex items-center gap-3">
                    <img src="assets/images/wadi-bina-logo.jpeg" alt="Logo" class="w-16 h-16 object-cover rounded-full border-2 border-amber-500 shadow" onerror="this.src='https://via.placeholder.com/60?text=Logo'">
                    <div>
                        <h2 class="text-lg font-black text-slate-900 leading-tight">شركة وادي بناء للنقل الدولي</h2>
                        <p class="text-xs text-slate-600">تقرير النسخة الاحتياطية الشاملة للنظام الموحد</p>
                    </div>
                </div>
                <div class="text-left text-xs space-y-1">
                    <div>تاريخ التقرير: <strong id="reportDateBadge" class="text-amber-700"></strong></div>
                    <div>المسؤول: <span id="reportUserBadge" class="font-bold"></span></div>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3 mb-6 text-xs bg-slate-100 p-4 rounded-xl border border-slate-200">
                <div>إجمالي التذاكر: <strong id="repTotalTkt" class="text-indigo-700 font-black text-sm">0</strong></div>
                <div>إجمالي فواتير الشحن: <strong id="repTotalCargo" class="text-emerald-700 font-black text-sm">0</strong></div>
                <div>إجمالي الذمم والآجال: <strong id="repTotalDebt" class="text-amber-700 font-black text-sm">0</strong></div>
            </div>

            <h3 class="font-bold text-sm text-slate-800 mb-2 border-b border-slate-300 pb-1">أحدث التذاكر المسجلة في النظام:</h3>
            <table class="w-full border-collapse text-xs mb-6">
                <thead>
                    <tr class="bg-slate-200 text-slate-800">
                        <th class="border border-slate-300 p-2">البوليصة</th>
                        <th class="border border-slate-300 p-2">الاسم</th>
                        <th class="border border-slate-300 p-2">الهاتف</th>
                        <th class="border border-slate-300 p-2">المسار</th>
                        <th class="border border-slate-300 p-2">المبلغ</th>
                        <th class="border border-slate-300 p-2">السداد</th>
                    </tr>
                </thead>
                <tbody id="repTicketsTbody"></tbody>
            </table>
        </div>

        <!-- فلتر الأفرع -->
        <div id="managerBranchFilterContainer" class="hidden bg-cardbg border border-bordergold p-3.5 rounded-2xl shadow-xl mb-6 flex flex-col sm:flex-row items-center justify-between gap-3 no-print">
            <span class="text-xs font-bold text-gold flex items-center gap-1.5"><i class="fa-solid fa-filter"></i> تصفية الأفرع (لوحة التحكم والمدراء):</span>
            <select id="selectedManagerBranch" onchange="refreshUI()" class="bg-darkbg border border-gold text-gold text-xs px-4 py-2.5 rounded-xl outline-none font-bold w-full sm:w-auto">
                <option value="ALL">🌐 جميع الأفرع مجتمعة (عجمان، ابوظبي، عمان، اليمن)</option>
                <option value="فرع عجمان">فرع عجمان</option>
                <option value="فرع ابوظبي">فرع ابوظبي</option>
                <option value="فرع عمان">فرع عمان</option>
                <option value="فرع اليمن">فرع اليمن</option>
            </select>
        </div>

        <!-- GLOBAL SEARCH & ADVANCED FILTERS -->
        <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow-xl mb-6 space-y-3">
            <div class="flex flex-col sm:flex-row items-center gap-3">
                <div class="relative w-full flex-1">
                    <i class="fa-solid fa-magnifying-glass absolute right-4 top-1/2 -translate-y-1/2 text-gold"></i>
                    <input type="text" id="globalSearchInput" oninput="handleGlobalSearch()" placeholder="بحث ذكي شامل: رقم البوليصة، اسم العميل، الهاتف، أو الصنف..." class="w-full bg-darkbg border border-zinc-700 rounded-xl pr-11 pl-4 py-3 text-xs text-zinc-100 outline-none focus:border-gold">
                </div>
                <select id="globalSearchType" onchange="handleGlobalSearch()" class="bg-darkbg border border-zinc-700 text-gold text-xs px-4 py-3 rounded-xl outline-none">
                    <option value="all">🌐 جميع السجلات</option>
                    <option value="ticket">🎫 تذاكر ركاب فقط</option>
                    <option value="cargo">📦 فواتير شحن فقط</option>
                </select>
                <button onclick="resetGlobalSearch()" id="btnResetSearch" class="bg-zinc-800 text-zinc-300 px-4 py-3 rounded-xl text-xs font-bold hover:bg-zinc-700">إلغاء</button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-zinc-800 text-xs">
                <div>
                    <label class="block text-[11px] text-zinc-400 mb-1 font-bold">فلترة حسب حالة السداد:</label>
                    <select id="advFilterPayment" onchange="handleGlobalSearch()" class="w-full bg-darkbg border border-zinc-700 text-gold rounded-xl px-3 py-2 outline-none font-bold">
                        <option value="all">كل حالات السداد</option>
                        <option value="مدفوع">مدفوع بالكامل</option>
                        <option value="الدفع عند الباص">الدفع عند الباص / آجل</option>
                        <option value="أجل بالامارات">أجل بالامارات</option>
                        <option value="الدفع باليمن">الدفع باليمن</option>
                        <option value="مؤجل باليمن">مؤجل باليمن</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-zinc-400 mb-1 font-bold">فلترة حسب مدينة الانطلاق:</label>
                    <select id="advFilterOrigin" onchange="handleGlobalSearch()" class="w-full bg-darkbg border border-zinc-700 text-gold rounded-xl px-3 py-2 outline-none font-bold">
                        <option value="all">كل نقاط الانطلاق</option>
                        <option value="عجمان">عجمان</option>
                        <option value="بني ياس">بني ياس</option>
                        <option value="العين">العين</option>
                        <option value="عبري">عبري</option>
                        <option value="شحن">شحن</option>
                        <option value="المكلا">المكلا</option>
                        <option value="القيضة">القيضة</option>
                        <option value="عدن">عدن</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] text-zinc-400 mb-1 font-bold">فلترة حسب الوجهة:</label>
                    <select id="advFilterDestination" onchange="handleGlobalSearch()" class="w-full bg-darkbg border border-zinc-700 text-gold rounded-xl px-3 py-2 outline-none font-bold">
                        <option value="all">كل الوجهات</option>
                        <option value="عدن">عدن</option>
                        <option value="المكلا">المكلا</option>
                        <option value="صنعاء">صنعاء</option>
                        <option value="القيضة">القيضة</option>
                        <option value="عمان">عمان</option>
                        <option value="بني ياس">بني ياس</option>
                        <option value="عجمان">عجمان</option>
                        <option value="العين">العين</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- TAB 0: DASHBOARD -->
        <section id="module-dashboard" class="tab-content space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow-xl flex items-center justify-between">
                    <div>
                        <span id="lblStat1" class="text-zinc-400 text-xs block">إجمالي حجوزات الركاب</span>
                        <h3 id="dashTotalPassengers" class="text-xl font-black text-gold mt-1">0</h3>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-gold/10 flex items-center justify-center text-gold text-lg"><i class="fa-solid fa-ticket"></i></div>
                </div>
                <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow-xl flex items-center justify-between">
                    <div>
                        <span class="text-zinc-400 text-xs block">إجمالي مصروفات السائقين</span>
                        <h3 id="dashTotalDriversExp" class="text-xl font-black text-red-400 mt-1">0 AED</h3>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-red-500/10 flex items-center justify-center text-red-400 text-lg"><i class="fa-solid fa-wallet"></i></div>
                </div>
                <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow-xl flex items-center justify-between">
                    <div>
                        <span id="lblStat3" class="text-zinc-400 text-xs block">إجمالي المصروفات العامة</span>
                        <h3 id="dashTotalExpenses" class="text-xl font-black text-red-400 mt-1">0 AED</h3>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-red-500/10 flex items-center justify-center text-red-400 text-lg"><i class="fa-solid fa-receipt"></i></div>
                </div>
                <div class="bg-cardbg border border-gold p-4 rounded-2xl shadow-xl flex items-center justify-between bg-opacity-50">
                    <div>
                        <span id="lblStat4" class="text-gold text-xs block font-bold">صافي رصيد الصندوق العام</span>
                        <h3 id="dashNetProfit" class="text-xl font-black text-amber-300 mt-1">0 AED</h3>
                    </div>
                    <div class="w-10 h-10 rounded-xl gold-gradient-bg flex items-center justify-center text-black text-lg"><i class="fa-solid fa-chart-line"></i></div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl">
                    <h3 id="lblChart1" class="text-gold font-bold text-xs mb-4 flex items-center gap-2"><i class="fa-solid fa-chart-column"></i> مقارنة الإيرادات والمصروفات المالية</h3>
                    <div class="relative h-64"><canvas id="financialBarChart"></canvas></div>
                </div>
                <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl">
                    <h3 id="lblChart2" class="text-gold font-bold text-xs mb-4 flex items-center gap-2"><i class="fa-solid fa-chart-pie"></i> نسب حالات سداد الفواتير والتذاكر</h3>
                    <div class="relative h-64 flex justify-center"><canvas id="paymentStatusPieChart"></canvas></div>
                </div>
            </div>
        </section>

        <!-- TAB DRIVERS: حسابات السائقين -->
        <section id="module-drivers" class="tab-content hidden space-y-6">
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <div class="flex justify-between items-center border-b border-zinc-800 pb-3">
                    <h3 class="text-gold font-extrabold text-sm flex items-center gap-2">
                        <i class="fa-solid fa-id-card-clip text-gold"></i> إنشاء وتسجيل جدول حساب رحلة السائق (ذهاب وعودة) وتحديث الصندوق تلقائياً   
                    </h3>
                    <button id="cancelEditDriverBtn" onclick="resetDriverForm()" class="hidden text-xs text-red-400 font-bold bg-red-950/40 border border-red-800 px-2.5 py-1 rounded-lg">إغلاق التعديل</button>
                </div>
                
                <form id="driverForm" onsubmit="handleSaveDriverAccount(event)" class="space-y-4">
                    <input type="hidden" id="driverEditId" value="">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">رقم الباص *</label>
                            <input type="text" id="drvBusNo" required placeholder="مثال: باص رقم 5" class="w-full bg-darkbg border border-gold rounded-xl p-2.5 text-xs text-zinc-100 outline-none font-bold" value="باص وادي بناء الرئيسي">
                        </div>
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">اسم السائق *</label>
                            <input type="text" id="drvName" required placeholder="اسم السائق الكامل" class="w-full bg-darkbg border border-gold rounded-xl p-2.5 text-xs text-zinc-100 outline-none font-bold">
                        </div>
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">تاريخ الرحلة *</label>
                            <input type="date" id="drvDate" required class="w-full bg-darkbg border border-gold rounded-xl p-2.5 text-xs text-zinc-100 outline-none font-bold">
                        </div>
                    </div>

                    <div class="bg-darkbg p-4 rounded-xl border border-zinc-800 space-y-3">
                        <span class="text-xs font-bold text-gold block mb-2">بنود المصروفات وحسابات الرحلة (تُجمع تلقائياً لأسفل الجدول وتُرحل للصندوق):</span>
                        <div class="overflow-x-auto">
                            <table class="w-full text-right text-xs" style="direction: inherit;">
                                <thead>
                                    <tr class="text-zinc-400 border-b border-zinc-800">
                                        <th class="p-2">الوصف</th>
                                        <th class="p-2 w-32 text-center">الروحة</th>
                                        <th class="p-2 w-32 text-center">الرجعة</th>
                                        <th class="p-2">ملاحظات</th>
                                    </tr>
                                </thead>
                                <tbody id="driverItemsRowsContainer"></tbody>
                                <tfoot>
                                    <tr class="bg-zinc-900 font-black text-gold border-t border-gold/40">
                                        <td class="p-2 text-left">إجمالي المبالغ:</td>
                                        <td id="formTotalRoha" class="p-2 text-center text-indigo-300">0</td>
                                        <td id="formTotalRajah" class="p-2 text-center text-emerald-300">0</td>
                                        <td class="p-2"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 bg-darkbg p-4 rounded-xl border border-gold">
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">حساب السائق للرحلة *</label>
                            <input type="number" step="any" id="drvTripDue" oninput="calculateDriverNet()" required class="w-full bg-zinc-900 border border-gold rounded-xl p-2.5 text-xs text-gold font-bold" value="2000">
                        </div>
                        <div>
                            <label class="block text-xs text-zinc-400 mb-1">متبقي حساب / سلف سابقة</label>
                            <input type="number" step="any" id="drvRemaining" oninput="calculateDriverNet()" class="w-full bg-zinc-900 border border-zinc-700 rounded-xl p-2.5 text-xs text-zinc-200" value="0">
                        </div>
                        <div>
                            <label class="block text-xs text-emerald-400 mb-1 font-bold">باقي حساب السائق (الصافي)</label>
                            <input type="text" id="drvNetDue" readonly class="w-full bg-zinc-900 border border-emerald-500 rounded-xl p-2.5 text-xs text-emerald-400 font-black" value="2000 AED">
                        </div>
                    </div>

                    <button type="submit" id="drvSubmitBtn" class="w-full gold-gradient-bg text-black font-black py-3 rounded-xl shadow">حفظ وتصديق حساب السائق وترحيل المصروفات للصندوق</button>
                    
                    <div id="driverEditAuditBox" class="hidden bg-zinc-900/90 border border-amber-500/40 rounded-xl p-3 text-xs text-zinc-300 mt-3">
                        <div class="font-bold text-gold mb-1.5 flex items-center gap-1.5">
                            <i class="fa-solid fa-clock-rotate-left"></i> سجل التواريخ والمستخدمين (من الإنشاء حتى آخر تعديل):
                        </div>
                        <div id="driverEditAuditList" class="space-y-1 text-[11px] text-zinc-400"></div>
                    </div>
                </form>
            </div>

            <div class="bg-cardbg border border-bordergold rounded-2xl overflow-hidden shadow-xl">
                <div class="p-4 border-b border-zinc-800 flex justify-between items-center">
                    <span class="font-bold text-gold text-xs">سجل حسابات السائقين ورحلات الذهاب والعودة (تنازلي)</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="driversTable">
                        <thead>
                            <tr>
                                <th>معرف الرحلة</th>
                                <th>تاريخ الرحلة</th>
                                <th>رقم الباص</th>
                                <th>اسم السائق</th>
                                <th>إجمالي المصروفات</th>
                                <th>باقي حساب السائق</th>
                                <th>الإجراءات والطباعة</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB TRIPS: إدارة الرحلات -->
        <section id="module-trips" class="tab-content hidden space-y-6">
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <div class="flex justify-between items-center border-b border-zinc-800 pb-3">
                    <h3 class="text-gold font-extrabold text-sm flex items-center gap-2">
                        <i class="fa-solid fa-bus text-gold"></i> <span id="tripFormTitle">إنشاء / تعديل رحلة</span>
                    </h3>
                    <button id="cancelEditTripBtn" onclick="resetTripForm()" class="hidden text-xs text-red-400 font-bold bg-red-950/40 border border-red-800 px-2.5 py-1 rounded-lg">إغلاق التعديل</button>
                </div>
                <form id="tripForm" onsubmit="handleSaveTrip(event)" class="grid grid-cols-1 sm:grid-cols-5 gap-3">
                    <input type="hidden" id="tripEditId" value="">
                    <div>
                        <label class="block text-xs text-gold mb-1 font-bold">تاريخ الرحلة (اختياري)</label>
                        <input type="date" id="tripDate" class="w-full bg-darkbg border border-gold rounded-xl p-2.5 text-xs text-zinc-100 outline-none font-bold">
                    </div>
                    <div>
                        <label class="block text-xs text-zinc-400 mb-1">خط سير الرحلة / الوجهة *</label>
                        <select id="tripRoute" class="w-full bg-darkbg border border-zinc-700 rounded-xl p-2.5 text-xs text-zinc-200 font-bold">
                            <option value="من الامارات لليمن">من الامارات لليمن</option>
                            <option value="من عمان لليمن">من عمان لليمن</option>
                            <option value="من اليمن للامارات">من اليمن للامارات</option>
                            <option value="من اليمن لعمان">من اليمن لعمان</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-zinc-400 mb-1">اسم السائق / الباص *</label>
                        <input type="text" id="tripBusInfo" required placeholder="مثال: باص رقم 1 - الكابتن" class="w-full bg-darkbg border border-zinc-700 rounded-xl p-2.5 text-xs text-zinc-200" value="باص وادي بناء الرئيسي">
                    </div>
                    <div>
                        <label class="block text-xs text-zinc-400 mb-1">حالة الرحلة *</label>
                        <select id="tripStatus" class="w-full bg-darkbg border border-zinc-700 rounded-xl p-2.5 text-xs text-zinc-200 font-bold">
                            <option value="مجدولة">مجدولة</option>
                            <option value="غادرت الرحلة">غادرت الرحلة</option>
                            <option value="مكتملة">مكتملة</option>
                            <option value="ملغاة">ملغاة</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button type="submit" id="tripSubmitBtn" class="w-full gold-gradient-bg text-black font-extrabold py-2.5 rounded-xl text-xs shadow">إنشاء الرحلة</button>
                    </div>
                </form>
            </div>

            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <h3 class="text-gold font-bold text-sm border-b border-zinc-800 pb-3"><i class="fa-solid fa-list-check ml-1"></i> قائمة الرحلات المجدولة والحالية (تنازلي)</h3>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="tripsTable">
                        <thead>
                            <tr>
                                <th>معرف الرحلة</th>
                                <th>تاريخ الرحلة</th>
                                <th>خط السير / الوجهة</th>
                                <th>معلومات الباص والسائق</th>
                                <th>الحالة</th>
                                <th>التذاكر المرتبطة</th>
                                <th>إجراءات / غادرت الرحلة / مانفيستو</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB 1: PASSENGERS -->
        <section id="module-passengers" class="tab-content hidden space-y-6">
            <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow-xl flex flex-col sm:flex-row justify-between items-center gap-3">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-calendar-day text-gold text-lg"></i>
                    <div>
                        <h3 id="lblPassHeader" class="text-xs font-bold text-gold">إدارة رحلات وتذاكر الركاب والركاب الإضافيين (مرتبة تنازلياً برقم التذكرة الأحدث أولاً)</h3>
                        <p id="lblPassSub" class="text-[11px] text-zinc-400">يبدأ رقم التذكرة تلقائياً من الرقم التالي لأحدث تذكرة مسجلة (ويُمنح كل راكب إضافي رقم تذكرة مستقل)</p>
                    </div>
                </div>
                <button onclick="openManifestModal()" id="btnManifestP" class="bg-indigo-600 hover:bg-indigo-500 text-white font-bold px-3 py-2 rounded-xl text-xs shadow"><i class="fa-solid fa-file-lines ml-1"></i> كشف الرحلة حسب التاريخ (Manifest)</button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                    <h2 class="text-gold font-extrabold text-base border-b border-zinc-800 pb-3 flex items-center justify-between">
                        <span><i class="fa-solid fa-ticket ml-1"></i> <span id="passFormTitle">إصدار تذكرة سفر جديدة</span></span>
                        <button id="cancelEditPassBtn" onclick="resetPassengerForm()" class="hidden text-xs text-red-400 font-bold bg-red-950/40 border border-red-800 px-2.5 py-1 rounded-lg">إغلاق التعديل</button>
                    </h2>
                    <form id="passengerForm" onsubmit="handleSavePassenger(event)" class="space-y-4">
                        <input type="hidden" id="passEditId" value="">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label id="lblTktNo" class="block text-xs text-gold mb-1 font-bold">رقم التذكرة (تلقائي) *</label>
                                <input type="text" id="passTicketNo" oninput="onPassengerCountChanged()" required class="w-full bg-zinc-900 border border-gold font-bold text-gold rounded-xl px-3 py-2 text-xs outline-none">
                            </div>
                            <div>
                                <label id="lblAgent" class="block text-xs text-gold mb-1 font-bold">ربط برحلة مجدولة *</label>
                                <select id="passTripSelect" required onchange="onTripSelectedForTicket()" class="w-full bg-darkbg border border-gold font-bold text-gold rounded-xl px-3 py-2 text-xs outline-none">
                                    <option value="">-- اختر الرحلة أولاً --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-gold mb-1 font-bold">اسم الوكيل *</label>
                                <input type="text" id="passAgent" required placeholder="اسم الوكيل أو الحاجز" class="w-full bg-darkbg border border-gold rounded-xl px-3 py-2 text-xs text-zinc-200 outline-none" value="أبو خالد">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs text-gold mb-1 font-bold">تاريخ الرحلة (تقويم منسدل)</label>
                                <input type="date" id="passDate" onchange="updateReportingTimeAutomatically()" class="w-full bg-darkbg border border-gold rounded-xl px-3 py-2 text-xs text-zinc-100 outline-none font-bold">
                            </div>
                            <div>
                                <label id="lblFare" class="block text-xs text-gold mb-1 font-bold">الإجمالي (درهم) *</label>
                                <input type="number" id="passManualTotal" required class="w-full bg-darkbg border border-gold font-bold text-gold rounded-xl px-3 py-2 text-xs outline-none" value="350">
                            </div>
                            <div>
                                <label id="lblCount" class="block text-xs text-zinc-400 mb-1">عدد الركاب *</label>
                                <select id="passCount" onchange="onPassengerCountChanged()" class="w-full bg-darkbg border border-zinc-800 rounded-xl px-3 py-2 text-xs text-zinc-200">
                                    <option value="1">1 راكب</option>
                                    <option value="2">2 ركاب</option>
                                    <option value="3">3 ركاب</option>
                                    <option value="4">4 ركاب</option>
                                    <option value="6">6 ركاب</option>
                                </select>
                            </div>
                        </div>

                        <div class="bg-darkbg p-3.5 rounded-xl border border-zinc-800 space-y-3">
                            <span id="lblMainPax" class="text-xs font-bold text-emerald-400 block"><i class="fa-solid fa-user ml-1"></i> بيانات الراكب الرئيسي</span>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <input type="text" id="passName" required placeholder="الاسم الكامل" class="bg-zinc-900 border border-zinc-800 rounded-xl p-2 text-xs text-zinc-200">
                                <input type="tel" id="passPhone" required placeholder="رقم الهاتف" class="bg-zinc-900 border border-zinc-800 rounded-xl p-2 text-xs text-zinc-200">
                                <input type="text" id="passPassport" required placeholder="رقم الجواز / الهوية" class="bg-zinc-900 border border-zinc-800 rounded-xl p-2 text-xs text-zinc-200">
                            </div>
                        </div>

                        <div id="extraPassengersContainer" class="space-y-3 hidden">
                            <span id="lblExtraPax" class="text-xs font-bold text-amber-400 block"><i class="fa-solid fa-users ml-1"></i> بيانات الركاب الإضافيين (كل راكب برقم تذكرة مستقل)</span>
                            <div id="extraPassengersRows" class="space-y-2"></div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs text-gold mb-1 font-bold">مكان الانطلاق *</label>
                                <select id="passOrigin" onchange="updateReportingTimeAutomatically()" class="w-full bg-darkbg border border-gold rounded-xl px-2.5 py-2 text-xs text-gold font-bold">
                                    <option value="عجمان">عجمان</option>
                                    <option value="بني ياس">بني ياس</option>
                                    <option value="العين">العين</option>
                                    <option value="عبري">عبري</option>
                                    <option value="شحن">شحن</option>
                                    <option value="المكلا">المكلا</option>
                                    <option value="القيضة">القيضة</option>
                                    <option value="عدن">عدن</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">الوجهة *</label>
                                <select id="passDestination" class="w-full bg-darkbg border border-zinc-800 rounded-xl px-2.5 py-2 text-xs text-zinc-200 font-bold">
                                    <option value="عدن" selected>عدن</option>
                                    <option value="المكلا">المكلا</option>
                                    <option value="صنعاء">صنعاء</option>
                                    <option value="القيضة">القيضة</option>
                                    <option value="عمان">عمان</option>
                                    <option value="بني ياس">بني ياس</option>
                                    <option value="عجمان">عجمان</option>
                                    <option value="العين">العين</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">حالة السداد *</label>
                                <select id="passPayMethod" class="w-full bg-darkbg border border-zinc-800 rounded-xl px-2.5 py-2 text-xs text-zinc-200">
                                    <option value="مدفوع">مدفوع</option>
                                    <option value="الدفع عند الباص">الدفع عند الباص</option>
                                    <option value="مؤجل باليمن">مؤجل باليمن</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs text-amber-400 mb-1 font-bold">وقت الحضور (تلقائي حسب مدينة الانطلاق والتاريخ) *</label>
                                <input type="text" id="passReportingTime" required class="w-full bg-darkbg border border-amber-500/80 font-bold text-amber-300 rounded-xl px-3 py-2 text-xs outline-none" value="4:00 عصراً">
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-300 mb-1 font-bold">ملاحظات التذكرة (اختياري)</label>
                                <input type="text" id="passNotes" placeholder="أدخل أي ملاحظات خاصة بالتذكرة أو الراكب..." class="w-full bg-darkbg border border-zinc-700 rounded-xl px-3 py-2 text-xs text-zinc-200 outline-none">
                            </div>
                        </div>
                        <button type="submit" id="passSubmitBtn" class="w-full gold-gradient-bg text-black font-black py-3 rounded-xl shadow-lg">حفظ وإصدار التذكرة</button>

                        <div id="passEditAuditBox" class="hidden bg-zinc-900/90 border border-amber-500/40 rounded-xl p-3 text-xs text-zinc-300 mt-3">
                            <div class="font-bold text-gold mb-1.5 flex items-center gap-1.5">
                                <i class="fa-solid fa-clock-rotate-left"></i> سجل التواريخ والمستخدمين (من الإنشاء حتى آخر تعديل):
                            </div>
                            <div id="passEditAuditList" class="space-y-1 text-[11px] text-zinc-400"></div>
                        </div>
                    </form>
                </div>

                <div class="bg-cardbg border border-bordergold p-5 rounded-2xl flex flex-col justify-between shadow-xl">
                    <div class="space-y-4">
                        <h3 id="lblPassStats" class="text-gold font-bold text-sm border-b border-zinc-800 pb-2">إحصائيات التذاكر</h3>
                        <div class="bg-zinc-900 p-3 rounded-xl border border-zinc-800 space-y-2 text-xs">
                            <div class="flex justify-between"><span id="lblTktCount">التذاكر المحجوزة:</span><strong id="statTicketCount" class="text-gold">0</strong></div>
                            <div class="flex justify-between"><span id="lblTktRev">إجمالي الإيرادات:</span><strong id="statTicketRevenue" class="text-emerald-400">0 AED</strong></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-cardbg border border-bordergold rounded-2xl overflow-hidden shadow-xl">
                <div class="p-4 border-b border-zinc-800 flex justify-between items-center">
                    <span id="lblPassLog" class="font-bold text-gold text-xs">سجل جميع التذاكر والركاب الإضافيين (ترتيب تنازلي)</span>
                    <button onclick="exportExcel('passengers')" class="bg-emerald-600 text-white px-3 py-1.5 rounded-xl text-xs font-bold"><i class="fa-solid fa-file-excel"></i> Excel</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="passengersTable">
                        <thead>
                            <tr>
                                <th id="thP1">البوليصة</th>
                                <th id="thP2">الوكيل</th>
                                <th id="thP3">الاسم الرئيسي</th>
                                <th id="thP4">الركاب الإضافيون</th>
                                <th id="thP5">الهاتف</th>
                                <th id="thP6">المسار</th>
                                <th id="thP7">تاريخ الرحلة</th>
                                <th id="thP8">المبلغ</th>
                                <th>ملاحظات</th>
                                <th id="thP9">السداد</th>
                                <th id="thP10">الفرع</th>
                                <th id="thP11">إجراءات / طباعة</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB 2: CARGO -->
        <section id="module-cargo" class="tab-content hidden space-y-6">
            <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow-xl flex flex-col sm:flex-row justify-between items-center gap-3">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-boxes-packing text-gold text-lg"></i>
                    <div>
                        <h3 id="lblCargoHeader" class="text-xs font-bold text-gold">إدارة فواتير الشحن والأصناف (مرتبة تنازلياً برقم الفاتورة الأحدث أولاً)</h3>
                        <p id="lblCargoSub" class="text-[11px] text-zinc-400">يبدأ رقم الفاتورة تلقائياً من الرقم التالي لأحدث فاتورة مسجلة</p>
                    </div>
                </div>
                <button onclick="openCargoManifestModal()" id="btnManifestC" class="bg-indigo-600 hover:bg-indigo-500 text-white font-bold px-3 py-2 rounded-xl text-xs shadow"><i class="fa-solid fa-file-lines ml-1"></i> كشف مانفيستو الشحن حسب التاريخ</button>
            </div>

            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <h2 class="text-gold font-extrabold text-base border-b border-zinc-800 pb-3 flex justify-between items-center">
                    <span><i class="fa-solid fa-boxes-packing ml-1"></i> <span id="cargoFormTitle">فاتورة أمتعة وبضائع (بأرقام كسرية دقيقة للأسعار)</span></span>
                    <button id="cancelEditCargoBtn" onclick="resetCargoForm()" class="hidden text-xs text-red-400 font-bold bg-red-950/40 border border-red-800 px-2.5 py-1 rounded-lg">إغلاق التعديل</button>
                </h2>
                <form id="cargoForm" onsubmit="handleSaveCargo(event)" class="space-y-4">
                    <input type="hidden" id="cargoEditId" value="">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                        <div>
                            <label id="lblInvNo" class="block text-xs text-gold mb-1 font-bold">رقم الفاتورة *</label>
                            <input type="text" id="cargoInvNo" required class="w-full bg-darkbg border border-gold font-bold text-gold rounded-xl px-3 py-2 text-xs outline-none">
                        </div>
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">ربط برحلة مجدولة (اختياري)</label>
                            <select id="cargoTripSelect" onchange="onTripSelectedForCargo()" class="w-full bg-darkbg border border-gold font-bold text-gold rounded-xl px-3 py-2 text-xs outline-none">
                                <option value="">-- اختر الرحلة المرتبطة --</option>
                            </select>
                        </div>
                        <div>
                            <label id="lblInvDate" class="block text-xs text-gold mb-1 font-bold">تاريخ الفاتورة (تقويم منسدل)</label>
                            <input type="date" id="cargoDate" class="w-full bg-darkbg border border-gold rounded-xl px-3 py-2 text-xs text-zinc-100 font-bold">
                        </div>
                        <div>
                            <label id="lblInvStatus" class="block text-xs text-zinc-400 mb-1">حالة السداد *</label>
                            <select id="cargoPaymentStatus" class="w-full bg-darkbg border border-zinc-800 rounded-xl px-3 py-2 text-xs text-zinc-200">
                                <option value="مدفوع">مدفوع</option>
                                <option value="أجل بالامارات">أجل بالامارات</option>
                                <option value="الدفع باليمن">الدفع باليمن</option>
                                <option value="مؤجل باليمن">مؤجل باليمن</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="bg-darkbg p-3 rounded-xl border border-zinc-800 space-y-2">
                            <span id="lblSenderBox" class="text-xs font-bold text-gold">بيانات المرسل</span>
                            <input type="text" id="cargoSenderName" required placeholder="اسم المرسل" class="w-full bg-zinc-900 border border-zinc-800 rounded p-2 text-xs">
                            <input type="tel" id="cargoSenderPhone" required placeholder="رقم الهاتف" class="w-full bg-zinc-900 border border-zinc-800 rounded p-2 text-xs">
                            <input type="text" id="cargoSenderAddress" required placeholder="العنوان" class="w-full bg-zinc-900 border border-zinc-800 rounded p-2 text-xs" value="عجمان">
                        </div>
                        <div class="bg-darkbg p-3 rounded-xl border border-zinc-800 space-y-2">
                            <span id="lblReceiverBox" class="text-xs font-bold text-emerald-400">بيانات المستلم</span>
                            <input type="text" id="cargoReceiverName" required placeholder="اسم المستلم" class="w-full bg-zinc-900 border border-zinc-800 rounded p-2 text-xs">
                            <input type="tel" id="cargoReceiverPhone" required placeholder="رقم الهاتف" class="w-full bg-zinc-900 border border-zinc-800 rounded p-2 text-xs">
                            <input type="text" id="cargoReceiverAddress" required placeholder="العنوان" class="w-full bg-zinc-900 border border-zinc-800 rounded p-2 text-xs" value="عدن">
                        </div>
                    </div>

                    <div class="bg-darkbg p-4 rounded-xl border border-zinc-800 space-y-3">
                        <div class="flex justify-between items-center border-b border-zinc-800 pb-2">
                            <span id="lblItemsList" class="text-xs font-bold text-gold"><i class="fa-solid fa-list-check ml-1"></i> أصناف الأمتعة (يدعم الأرقام الكسرية الدقيقة)</span>
                            <button type="button" onclick="addCargoItemRow()" id="btnAddItem" class="bg-gold text-black font-extrabold px-3 py-1 rounded text-xs hover:bg-gold-400"><i class="fa-solid fa-plus ml-1"></i> إضافة صنف</button>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-right text-xs" id="cargoItemsBuilderTable" style="direction: inherit;">
                                <thead>
                                    <tr class="text-zinc-400 border-b border-zinc-800">
                                        <th class="p-2" id="thBDesc">الوصف</th>
                                        <th class="p-2 w-24" id="thBQty">العدد</th>
                                        <th class="p-2 w-40" id="thBPrice">السعر الإجمالي للصنف (كسري)</th>
                                        <th class="p-2 w-12 text-center" id="thBDel">حذف</th>
                                    </tr>
                                </thead>
                                <tbody id="cargoItemsRowsContainer"></tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs text-zinc-300 mb-1 font-bold">ملاحظات فاتورة الشحن (اختياري)</label>
                        <input type="text" id="cargoNotes" placeholder="أدخل أي ملاحظات إضافية على الشحنة أو التسليم..." class="w-full bg-darkbg border border-zinc-700 rounded-xl px-3 py-2 text-xs text-zinc-200 outline-none">
                    </div>

                    <div class="flex justify-between items-center bg-zinc-900 p-4 rounded-xl border border-gold">
                        <span id="lblTotalCalc" class="text-xs font-bold text-zinc-300">الإجمالي النهائي المحسوب للأصناف:</span>
                        <span id="cargoCalculatedTotal" class="text-lg font-black text-gold">0 AED</span>
                        <input type="hidden" id="cargoManualTotal" value="0">
                    </div>

                    <button type="submit" id="cargoSubmitBtn" class="w-full gold-gradient-bg text-black font-black py-3 rounded-xl shadow">حفظ فاتورة الشحن والأصناف</button>

                    <div id="cargoEditAuditBox" class="hidden bg-zinc-900/90 border border-amber-500/40 rounded-xl p-3 text-xs text-zinc-300 mt-3">
                        <div class="font-bold text-gold mb-1.5 flex items-center gap-1.5">
                            <i class="fa-solid fa-clock-rotate-left"></i> سجل التواريخ والمستخدمين (من الإنشاء حتى آخر تعديل):
                        </div>
                        <div id="cargoEditAuditList" class="space-y-1 text-[11px] text-zinc-400"></div>
                    </div>
                </form>
            </div>

            <div class="bg-cardbg border border-bordergold rounded-2xl overflow-hidden shadow-xl">
                <div class="p-4 border-b border-zinc-800 flex justify-between items-center">
                    <span id="lblCargoLog" class="font-bold text-gold text-xs">سجل فواتير الشحن والأصناف (ترتيب تنازلي)</span>
                    <button onclick="exportExcel('cargo')" class="bg-emerald-600 text-white px-3 py-1.5 rounded-xl text-xs font-bold"><i class="fa-solid fa-file-excel"></i> Excel</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="cargoTable">
                        <thead>
                            <tr>
                                <th id="thC1">الفاتورة</th>
                                <th id="thC2">التاريخ</th>
                                <th id="thC3">المرسل</th>
                                <th id="thC4">المستلم وعنوانه</th>
                                <th>الرحلة المرتبطة</th>
                                <th id="thC5">عدد الأصناف</th>
                                <th id="thC6">الإجمالي</th>
                                <th>ملاحظات</th>
                                <th id="thC7">الحالة</th>
                                <th id="thC8">الفرع</th>
                                <th id="thC9">إجراءات / طباعة</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB TRANSIT VISAS: إدارة تأشيرات العبور -->
        <section id="module-transit" class="tab-content hidden space-y-6">
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <div class="flex justify-between items-center border-b border-zinc-800 pb-3">
                    <h2 class="text-gold font-extrabold text-base flex items-center gap-2">
                        <i class="fa-solid fa-passport text-gold"></i>
                        <span id="transitFormTitle">إنشاء فاتورة تأشيرة عبور جديدة</span>
                    </h2>
                    <button id="cancelEditTransitBtn" onclick="resetTransitForm()" class="hidden text-xs text-red-400 font-bold bg-red-950/40 border border-red-800 px-2.5 py-1 rounded-lg">إغلاق التعديل</button>
                </div>

                <form id="transitForm" onsubmit="handleSaveTransit(event)" class="space-y-4">
                    <input type="hidden" id="transitEditId" value="">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">رقم الفاتورة (قابل للتعديل) *</label>
                            <input type="text" id="transitInvNo" required class="w-full bg-darkbg border border-gold font-bold text-gold rounded-xl px-3 py-2 text-xs outline-none">
                        </div>
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">الوكيل *</label>
                            <input type="text" id="transitAgent" required placeholder="اسم الوكيل" class="w-full bg-darkbg border border-gold rounded-xl px-3 py-2 text-xs text-zinc-100 outline-none" value="مباشر">
                        </div>
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">الاسم الكامل *</label>
                            <input type="text" id="transitName" required placeholder="اسم صاحب التأشيرة" class="w-full bg-darkbg border border-zinc-700 rounded-xl px-3 py-2 text-xs text-zinc-100 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">رقم الجواز *</label>
                            <input type="text" id="transitPassport" required placeholder="رقم جواز السفر" class="w-full bg-darkbg border border-zinc-700 rounded-xl px-3 py-2 text-xs text-zinc-100 outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">الهوية *</label>
                            <select id="transitIdentity" onchange="onTransitIdentityChange()" required class="w-full bg-darkbg border border-gold font-bold text-gold rounded-xl px-3 py-2 text-xs outline-none">
                                <option value="زيارة">زيارة (150 - 200 درهم)</option>
                                <option value="مقيم">مقيم (80 - 100 درهم)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gold mb-1 font-bold">رقم الطلب *</label>
                            <input type="text" id="transitRequestNo" required placeholder="أدخل رقم الطلب" class="w-full bg-darkbg border border-zinc-700 rounded-xl px-3 py-2 text-xs text-zinc-100 outline-none">
                        </div>
                        <div>
                            <label id="transitAmountLabel" class="block text-xs text-emerald-400 mb-1 font-bold">المبلغ (درهم - النطاق المسموح: 150 إلى 200) *</label>
                            <input type="number" step="any" id="transitAmount" min="150" max="200" value="150" required class="w-full bg-darkbg border border-emerald-500 font-bold text-emerald-400 rounded-xl px-3 py-2 text-xs outline-none">
                        </div>
                    </div>

                    <button type="submit" id="transitSubmitBtn" class="w-full gold-gradient-bg text-black font-black py-3 rounded-xl shadow-lg">
                        حفظ وإنشاء فاتورة تأشيرة العبور
                    </button>

                    <div id="transitEditAuditBox" class="hidden bg-zinc-900/90 border border-amber-500/40 rounded-xl p-3 text-xs text-zinc-300 mt-3">
                        <div class="font-bold text-gold mb-1.5 flex items-center gap-1.5">
                            <i class="fa-solid fa-clock-rotate-left"></i> سجل التواريخ والمستخدمين (من الإنشاء حتى آخر تعديل):
                        </div>
                        <div id="transitEditAuditList" class="space-y-1 text-[11px] text-zinc-400"></div>
                    </div>
                </form>
            </div>

            <div class="bg-cardbg border border-bordergold rounded-2xl overflow-hidden shadow-xl">
                <div class="p-4 border-b border-zinc-800 flex justify-between items-center">
                    <span class="font-bold text-gold text-xs">سجل فواتير تأشيرات العبور (اختيار حالة السداد مباشرة بعد التسجيل)</span>
                    <button onclick="exportTransitExcel()" class="bg-emerald-600 text-white px-3 py-1.5 rounded-xl text-xs font-bold"><i class="fa-solid fa-file-excel"></i> Excel</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="transitTable">
                        <thead>
                            <tr>
                                <th>رقم الفاتورة</th>
                                <th>الوكيل</th>
                                <th>الاسم</th>
                                <th>رقم الجواز</th>
                                <th>الهوية</th>
                                <th>رقم الطلب</th>
                                <th>المبلغ</th>
                                <th>حالة السداد (اختيار مباشر)</th>
                                <th>إجراءات</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB SALARIES & EMPLOYEES: إدارة الرواتب والموظفين -->
        <section id="module-salaries" class="tab-content hidden space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- إضافة/تعديل موظف أو سائق -->
                <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                    <div class="flex justify-between items-center border-b border-zinc-800 pb-3">
                        <h3 class="text-gold font-extrabold text-sm flex items-center gap-2">
                            <i class="fa-solid fa-user-plus text-gold"></i> <span id="empFormTitle">إضافة موظف أو سائق جديد</span>
                        </h3>
                        <button id="cancelEditEmpBtn" onclick="resetEmployeeForm()" class="hidden text-xs text-red-400 font-bold bg-red-950/40 border border-red-800 px-2.5 py-1 rounded-lg">إغلاق التعديل</button>
                    </div>
                    <form id="employeeForm" onsubmit="handleSaveEmployee(event)" class="space-y-3">
                        <input type="hidden" id="empEditId" value="">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs text-gold mb-1 font-bold">الاسم الكامل *</label>
                                <input type="text" id="empName" required placeholder="اسم الموظف أو السائق" class="w-full bg-darkbg border border-zinc-700 rounded-xl p-2.5 text-xs text-zinc-100 outline-none">
                            </div>
                            <div>
                                <label class="block text-xs text-gold mb-1 font-bold">الصفة الوظيفية ونظام الحساب *</label>
                                <select id="empRoleType" onchange="onEmpRoleTypeChange()" class="w-full bg-darkbg border border-gold rounded-xl p-2.5 text-xs text-gold font-bold outline-none">
                                    <option value="سائق">🚌 سائق (حساب بالرحلة)</option>
                                    <option value="موظف">💼 موظف إداري / فرع (مرتب شهري)</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label id="empBaseRateLabel" class="block text-xs text-emerald-400 mb-1 font-bold">أجر الرحلة الواحدة (درهم) *</label>
                                <input type="number" step="any" id="empBaseRate" required value="2000" class="w-full bg-darkbg border border-emerald-500 rounded-xl p-2.5 text-xs text-emerald-300 font-bold outline-none">
                            </div>
                            <div>
                                <label id="empWorkUnitsLabel" class="block text-xs text-indigo-300 mb-1 font-bold">عدد الرحلات المستحقة *</label>
                                <input type="number" step="any" id="empWorkUnits" required value="0" class="w-full bg-darkbg border border-indigo-500 rounded-xl p-2.5 text-xs text-indigo-300 font-bold outline-none">
                            </div>
                        </div>
                        <button type="submit" id="empSubmitBtn" class="w-full gold-gradient-bg text-black font-black py-2.5 rounded-xl text-xs shadow">حفظ بيانات الموظف / السائق</button>

                        <div id="empEditAuditBox" class="hidden bg-zinc-900/90 border border-amber-500/40 rounded-xl p-3 text-xs text-zinc-300 mt-2">
                            <div class="font-bold text-gold mb-1 flex items-center gap-1.5">
                                <i class="fa-solid fa-clock-rotate-left"></i> سجل التواريخ والمستخدمين:
                            </div>
                            <div id="empEditAuditList" class="space-y-1 text-[11px] text-zinc-400"></div>
                        </div>
                    </form>
                </div>

                <!-- إصدار سند سلفة -->
                <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                    <h3 class="text-amber-400 font-extrabold text-sm border-b border-zinc-800 pb-3 flex items-center gap-2">
                        <i class="fa-solid fa-hand-holding-dollar text-amber-400"></i> إصدار سند سلفة (تُخصم تلقائياً من حساب الموظف/السائق)
                    </h3>
                    <form id="advanceForm" onsubmit="handleSaveAdvance(event)" class="space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs text-gold mb-1 font-bold">اختر الموظف أو السائق *</label>
                                <select id="advEmpSelect" required class="w-full bg-darkbg border border-gold rounded-xl p-2.5 text-xs text-gold font-bold outline-none">
                                    <option value="">-- اختر الاسم --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-amber-400 mb-1 font-bold">مبلغ السلفة (درهم) *</label>
                                <input type="number" step="any" id="advAmount" required min="1" placeholder="0" class="w-full bg-darkbg border border-amber-500 rounded-xl p-2.5 text-xs text-amber-300 font-bold outline-none">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1 font-bold">تاريخ السلفة *</label>
                                <input type="date" id="advDate" required class="w-full bg-darkbg border border-zinc-700 rounded-xl p-2.5 text-xs text-zinc-100 outline-none">
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1 font-bold">ملاحظات السلفة</label>
                                <input type="text" id="advNote" placeholder="تفاصيل السلفة..." class="w-full bg-darkbg border border-zinc-700 rounded-xl p-2.5 text-xs text-zinc-100 outline-none">
                            </div>
                        </div>
                        <button type="submit" class="w-full bg-amber-600 hover:bg-amber-500 text-black font-black py-2.5 rounded-xl text-xs shadow">
                            <i class="fa-solid fa-file-invoice-dollar ml-1"></i> إصدار سند سلفة وخصمها تلقائياً
                        </button>
                    </form>
                </div>
            </div>

            <!-- جدول كشف الرواتب والمستحقات -->
            <div class="bg-cardbg border border-bordergold rounded-2xl overflow-hidden shadow-xl">
                <div class="p-4 border-b border-zinc-800 flex justify-between items-center flex-wrap gap-2">
                    <span class="font-bold text-gold text-xs"><i class="fa-solid fa-money-check-dollar ml-1"></i> كشف الرواتب ومستحقات السائقين والموظفين</span>
                    <span class="text-[11px] text-zinc-400">ملاحظة: الضغط على (استلام نقدي) يصدر سند صرف رسمي باسم المستلم ويصفر الرصيد المستحق</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="employeesSalaryTable">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th>الصفة ونظام الحساب</th>
                                <th>المعدل الأساسي</th>
                                <th>الرحلات / الأشهر</th>
                                <th>إجمالي المستحق</th>
                                <th>السلفيات المخصومة</th>
                                <th>صافي المتبقي للصرف</th>
                                <th>الفرع</th>
                                <th>الإجراءات والقبض النقدي</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB 3: FINANCIALS -->
        <section id="module-financials" class="tab-content hidden space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow">
                    <span id="lblFin1" class="text-[11px] text-zinc-400 block">إجمالي التذاكر والشحن المدفوع</span>
                    <strong id="finRevSum" class="text-lg font-black text-emerald-400">0 AED</strong>
                </div>
                <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow">
                    <span class="text-[11px] text-zinc-400 block">مصروفات رحلات السائقين</span>
                    <strong id="finDriverExpSum" class="text-lg font-black text-red-400">0 AED</strong>
                </div>
                <div class="bg-cardbg border border-bordergold p-4 rounded-2xl shadow">
                    <span id="lblFin3" class="text-[11px] text-zinc-400 block">سندات الصرف العامة والرواتب</span>
                    <strong id="finExpensesSum" class="text-lg font-black text-red-400">0 AED</strong>
                </div>
                <div class="bg-cardbg border border-gold p-4 rounded-2xl shadow">
                    <span id="lblFin4" class="text-[11px] text-gold block">صافي رصيد الصندوق العام (تذاكر+شحن مدفوع+سندات قبض)</span>
                    <strong id="finNetBoxSum" class="text-lg font-black text-amber-400">0 AED</strong>
                </div>
            </div>

            <!-- DAILY CASH REGISTER CLOSING & HANDOVER REPORT (إغلاق الصندوق اليومي وتصفية الوردية) -->
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <div class="flex justify-between items-center border-b border-zinc-800 pb-3 flex-wrap gap-2">
                    <h3 class="text-gold font-bold text-sm flex items-center gap-2">
                        <i class="fa-solid fa-cash-register text-emerald-400"></i>
                        <span>تقرير إغلاق الصندوق اليومي وتصفية الوردية (Daily Cash Handover)</span>
                    </h3>
                    <div class="flex items-center gap-2 flex-wrap">
                        <input type="date" id="dailyCloseDate" onchange="renderDailyCashClosingReport()" class="bg-darkbg border border-gold text-gold text-xs px-3 py-1.5 rounded-xl font-bold outline-none">
                        <button onclick="exportDailyClosingPDF()" class="bg-red-600 hover:bg-red-500 text-white px-3 py-1.5 rounded-xl text-xs font-bold shadow"><i class="fa-solid fa-file-pdf ml-1"></i> تصدير كشف الإغلاق PDF</button>
                    </div>
                </div>
                <div id="dailyClosingCaptureArea" class="grid grid-cols-1 sm:grid-cols-5 gap-3 bg-darkbg p-4 rounded-xl border border-zinc-800 text-xs">
                    <div class="bg-zinc-900 p-3 rounded-xl border border-zinc-800">
                        <span class="text-zinc-400 block mb-1">تذاكر اليوم المدفوعة:</span>
                        <strong id="dcTicketsPaid" class="text-emerald-400 text-base font-black">0 AED</strong>
                    </div>
                    <div class="bg-zinc-900 p-3 rounded-xl border border-zinc-800">
                        <span class="text-zinc-400 block mb-1">شحن اليوم المدفوع:</span>
                        <strong id="dcCargoPaid" class="text-indigo-400 text-base font-black">0 AED</strong>
                    </div>
                    <div class="bg-zinc-900 p-3 rounded-xl border border-zinc-800">
                        <span class="text-zinc-400 block mb-1">تأشيرات وسندات قبض:</span>
                        <strong id="dcOtherIn" class="text-amber-300 text-base font-black">0 AED</strong>
                    </div>
                    <div class="bg-zinc-900 p-3 rounded-xl border border-zinc-800">
                        <span class="text-zinc-400 block mb-1">مصروفات وسندات صرف اليوم:</span>
                        <strong id="dcTotalOut" class="text-red-400 text-base font-black">0 AED</strong>
                    </div>
                    <div class="bg-zinc-900 p-3 rounded-xl border border-gold">
                        <span class="text-gold font-bold block mb-1">صافي النقدية للتسليم اليوم:</span>
                        <strong id="dcNetCash" class="text-gold text-base font-black">0 AED</strong>
                    </div>
                </div>
            </div>

            <!-- DEPARTED TRIPS ACCOUNTS MANAGEMENT -->
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <div class="flex justify-between items-center border-b border-zinc-800 pb-3 flex-wrap gap-2">
                    <h3 class="text-gold font-bold text-sm flex items-center gap-2">
                        <i class="fa-solid fa-plane-departure text-indigo-400"></i>
                        <span>الرحلات التي غادرت وإدارة حساباتها (إضافة وتعديل التذاكر وفواتير الشحن والمدفوعات)</span>
                    </h3>
                    <span class="text-[11px] text-zinc-400">الوسيلة الوحيدة لعرض وإضافة تذكرة أو فاتورة لرحلة غادرت هي من هنا عبر الإدارة المالية</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="finDepartedTripsTable">
                        <thead>
                            <tr>
                                <th>معرف الرحلة</th>
                                <th>تاريخ الرحلة</th>
                                <th>خط السير / الوجهة</th>
                                <th>الباص والسائق</th>
                                <th>عدد التذاكر</th>
                                <th>فواتير الشحن</th>
                                <th>إجمالي المبالغ</th>
                                <th>المدفوع</th>
                                <th>المتبقي / الآجل</th>
                                <th>مصروفات السائق</th>
                                <th>صافي ربح الرحلة</th>
                                <th>إدارة وحسابات الرحلة</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <!-- VOUCHERS -->
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <h3 id="lblVoucherHead" class="text-gold font-bold text-sm border-b border-zinc-800 pb-3">سندات القبض والصرف والنثريات</h3>
                <form id="voucherForm" onsubmit="handleSaveVoucher(event)" class="grid grid-cols-1 sm:grid-cols-6 gap-3 bg-darkbg p-4 rounded-xl border border-zinc-800">
                    <select id="vType" class="bg-zinc-900 border border-zinc-700 rounded p-2 text-xs text-zinc-200">
                        <option value="قبض">سند قبض</option>
                        <option value="صرف">سند صرف</option>
                    </select>
                    <input type="date" id="vDate" class="bg-zinc-900 border border-gold rounded p-2 text-xs text-gold font-bold">
                    <input type="number" step="any" id="vAmount" required placeholder="المبلغ" class="bg-zinc-900 border border-gold rounded p-2 text-xs text-gold font-bold">
                    <input type="text" id="vReceiver" required placeholder="اسم المستلم (المستلم/المسلم إليه)..." class="bg-zinc-900 border border-zinc-700 rounded p-2 text-xs text-zinc-200">
                    <input type="text" id="vDesc" required placeholder="البيان والتفاصيل..." class="bg-zinc-900 border border-zinc-700 rounded p-2 text-xs text-zinc-200 sm:col-span-2">
                    <button type="submit" id="btnSaveV" class="gold-gradient-bg text-black font-extrabold py-2 rounded text-xs sm:col-span-6 shadow">حفظ السند المالي</button>
                </form>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="vouchersTable">
                        <thead>
                            <tr>
                                <th id="thV1">النوع</th>
                                <th id="thV2">التاريخ</th>
                                <th id="thV3">اسم المستلم</th>
                                <th id="thV4">البيان</th>
                                <th id="thV5">المبلغ</th>
                                <th id="thV7">الفرع</th>
                                <th id="thV8">إجراء</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <!-- سجل المصروفات العامة -->
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <h3 class="text-gold font-bold text-sm border-b border-zinc-800 pb-3">سجل المصروفات العامة (يشمل مصروفات رحلات السائقين المرحلة تلقائياً)</h3>
                <div class="overflow-x-auto">
                    <table class="custom-table" id="expensesLogTable">
                        <thead>
                            <tr>
                                <th>مصدر المصروف</th>
                                <th>التاريخ</th>
                                <th>البيان والتفاصيل</th>
                                <th>المبلغ</th>
                                <th>الفرع</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <!-- DEBT INVOICES REGISTER -->
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <div class="flex justify-between items-center border-b border-zinc-800 pb-3">
                    <h3 id="lblDebtHead" class="text-gold font-bold text-sm"><i class="fa-solid fa-file-invoice-dollar ml-1"></i> فواتير وحسابات الذمم الآجلة</h3>
                    <button onclick="switchFinancialSubTab('create-debt-inv')" id="btnNewDebt" class="gold-gradient-bg text-black px-3 py-1.5 rounded-xl text-xs font-bold">إنشاء فاتورة آجل</button>
                </div>
                <div id="fin-sub-debts">
                    <div class="overflow-x-auto">
                        <table class="custom-table" id="debtInvoicesTable">
                            <thead>
                                <tr>
                                    <th id="thD1">الفاتورة</th>
                                    <th id="thD2">التاريخ</th>
                                    <th id="thD3">الاسم</th>
                                    <th id="thD4">الهاتف</th>
                                    <th id="thD5">المجموع</th>
                                    <th id="thD6">المدفوع</th>
                                    <th id="thD7">المتبقي</th>
                                        <th id="thD8">الفرع</th>
                                    <th id="thD9">إجراءات / PDF</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

                <div id="fin-sub-create-debt-inv" class="hidden bg-darkbg p-4 rounded-xl border border-gold space-y-3">
                    <h4 id="lblDebtFormTitle" class="text-gold font-bold text-xs">إصدار فاتورة حساب آجل جديدة (يبدأ تسلسلها تلقائياً من الرقم التالي)</h4>
                    <form id="debtInvoiceForm" onsubmit="handleSaveDebtInvoice(event)" class="space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <input type="text" id="debtInvNo" required class="bg-zinc-900 border border-gold p-2 text-xs text-gold font-bold rounded outline-none">
                            <input type="date" id="debtInvDate" class="bg-zinc-900 border border-gold p-2 text-xs font-bold rounded">
                            <input type="text" id="debtInvCustomerName" required placeholder="اسم العميل" class="bg-zinc-900 border border-zinc-700 p-2 text-xs rounded">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <input type="tel" id="debtInvCustomerPhone" required placeholder="رقم الهاتف" class="bg-zinc-900 border border-zinc-700 p-2 text-xs rounded">
                            <input type="text" id="debtInvCustomerAddress" required placeholder="العنوان" class="bg-zinc-900 border border-zinc-700 p-2 text-xs rounded">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <input type="number" step="any" id="debtInvSubTotal" required placeholder="المجموع الكلي" class="bg-zinc-900 border border-zinc-700 p-2 text-xs rounded">
                            <input type="number" step="any" id="debtInvPaidAmount" required placeholder="المدفوع" class="bg-zinc-900 border border-emerald-500 p-2 text-xs text-emerald-400 rounded" value="0">
                            <input type="number" step="any" id="debtInvNetTotal" required placeholder="المتبقي" class="bg-zinc-900 border border-gold p-2 text-xs text-gold font-bold rounded">
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" id="btnSaveDebt" class="gold-gradient-bg text-black font-bold px-4 py-2 rounded text-xs">حفظ وإصدار</button>
                            <button type="button" onclick="switchFinancialSubTab('debts')" id="btnCancelDebt" class="bg-zinc-800 text-zinc-300 px-4 py-2 rounded text-xs">إغلاق</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>

        <!-- TAB 4: USERS MANAGEMENT -->
        <section id="module-users" class="tab-content hidden space-y-6">
            <div class="bg-cardbg border border-bordergold p-5 rounded-2xl shadow-xl space-y-4">
                <h3 class="text-gold font-bold text-sm border-b border-zinc-800 pb-3 flex items-center justify-between">
                    <span><i class="fa-solid fa-users-gear ml-1"></i> لوحة إدارة المستخدمين وصلاحيات الأفرع (مدير عام / محاسب / مدير فرع / موظف)</span>
                </h3>
                
                <form id="userForm" onsubmit="handleSaveUser(event)" class="bg-darkbg p-4 rounded-xl border border-zinc-800 space-y-3">
                    <input type="hidden" id="userEditOriginalName" value="">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-xs text-zinc-400 mb-1 font-bold">اسم المستخدم</label>
                            <input type="text" id="manageUsername" required class="w-full bg-zinc-900 border border-zinc-700 rounded p-2 text-xs text-zinc-100" placeholder="اسم المستخدم">
                        </div>
                        <div>
                            <label class="block text-xs text-zinc-400 mb-1 font-bold">كلمة المرور</label>
                            <input type="text" id="managePassword" required class="w-full bg-zinc-900 border border-gold rounded p-2 text-xs text-gold font-bold" placeholder="كلمة المرور">
                        </div>
                        <div>
                            <label class="block text-xs text-zinc-400 mb-1 font-bold">الدور والصلاحية</label>
                            <select id="manageRole" class="w-full bg-zinc-900 border border-zinc-700 rounded p-2 text-xs text-zinc-200 font-bold">
                                <option value="مدير عام">👑 مدير عام (كل الأفرع والصلاحيات)</option>
                                <option value="محاسب">🧮 محاسب (المالية والرواتب والسائقين)</option>
                                <option value="مدير فرع">⭐ مدير فرع</option>
                                <option value="موظف">👤 موظف</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-zinc-400 mb-1 font-bold">فرع الشركة</label>
                            <select id="manageBranch" class="w-full bg-zinc-900 border border-zinc-700 rounded p-2 text-xs text-zinc-200 font-bold">
                                <option value="فرع عجمان">فرع عجمان</option>
                                <option value="فرع ابوظبي">فرع ابوظبي</option>
                                <option value="فرع عمان">فرع عمان</option>
                                <option value="فرع اليمن">فرع اليمن</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex gap-2 pt-2">
                        <button type="submit" id="userSubmitBtn" class="gold-gradient-bg text-black font-bold px-4 py-2 rounded text-xs">إضافة مستخدم جديد</button>
                        <button type="button" onclick="resetUserForm()" class="bg-zinc-800 text-zinc-300 px-4 py-2 rounded text-xs">إغلاق</button>
                    </div>
                </form>

                <div class="overflow-x-auto">
                    <table class="custom-table" id="usersTable">
                        <thead>
                            <tr>
                                <th>اسم المستخدم</th>
                                <th>كلمة المرور</th>
                                <th>الصلاحية والوظيفة</th>
                                <th>الفرع التابع له</th>
                                <th>إجراءات</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>

    </main>
    </div> <!-- End of sidebar + main wrapper -->

    <!-- FIREBASE MODULAR SDK v13.2.0 & APP LOGIC -->
    <script type="module">
        import { initializeApp } from "https://www.gstatic.com/firebasejs/13.2.0/firebase-app.js";
        import { getDatabase, ref, onValue, set, get } from "https://www.gstatic.com/firebasejs/13.2.0/firebase-database.js";

        const { jsPDF } = window.jspdf;

        const firebaseConfig = {
            apiKey: "AIzaSyCX0AnjNnffeRCFGDugKeOI8k8adJC1aqs",
            authDomain: "wadi-bana-b585b.firebaseapp.com",
            databaseURL: "https://wadi-bana-b585b-default-rtdb.firebaseio.com/",
            projectId: "wadi-bana-b585b",
            storageBucket: "wadi-bana-b585b.firebasestorage.app",
            messagingSenderId: "57806694102",
            appId: "1:57806694102:web:8b2f38f1b86c0240290b77"
        };

        let useFirebase = true;
        let rtdb = null;
        try {
            const app = initializeApp(firebaseConfig);
            rtdb = getDatabase(app);
        } catch(e) {
            console.warn("Firebase init fallback:", e);
            useFirebase = false;
        }

        let currentUser = JSON.parse(localStorage.getItem('WADI_BINA_USER')) || null;
        let currentLang = localStorage.getItem('WADI_BINA_LANG') || 'ar';
        let currentTab = 'dashboard';
        let currentPreviewTicket = null;
        let currentPreviewCargo = null;
        let financeOverrideDepartedTripId = null;

        const DEFAULT_USERS = [
            { username: 'محمود', password: '102030', role: 'مدير عام', branch: 'فرع عجمان' },
            { username: 'وليد السيد', password: '708090', role: 'مدير عام', branch: 'فرع عجمان' },
            { username: 'يوسف', password: '405060', role: 'موظف', branch: 'فرع اليمن' },
            { username: 'خالد', password: '056054', role: 'مدير عام', branch: 'فرع عجمان' }
        ];

        const standardDriverItems = [
            "العهده", "ديزل", "رسوم عبور", "رسوم مخلص جمارك", "رسوم متفرقة",
            "استلام امانات", "تسليم امانات", "ركاب عمان/العين", "ركاب اليمن", "متفرقات", "صيانة", "متبقي حساب"
        ];

        let db = {
            trips: [
                { id: "trip_1794143414766", date: "2026-11-11", route: "من الامارات لليمن", busInfo: "باص الرحلة الأساسي (الأربعاء)", status: "مجدولة", createdBy: "محمود" }
            ],
            drivers: [],
            employees: [],
            passengers: [
                { id: "140", tripId: "trip_1794143414766", agent: "النظام", name: "محسن فيصل احمد", phone: "0508200749", passport: "12605475", passengerCount: 1, extraPassengers: [], origin: "عجمان", destination: "عدن", date: "2026-11-11", reportingTime: "4:00 عصراً", fare: 350, payMethod: "مدفوع", branch: "فرع عجمان", createdBy: "محمود", createdAt: "2026-11-11 10:00", auditLog: [{action: "إنشاء التذكرة", user: "محمود", time: "2026-11-11 10:00"}] }
            ],
            cargo: [
                {
                  "id": "150",
                  "tripId": "trip_1794143414766",
                  "date": "2026-11-11",
                  "sender": "احمد منصور",
                  "senderPhone": "0505030704",
                  "senderAddress": "عجمان",
                  "receiver": "عيسى رياض",
                  "receiverPhone": "779883337-783256789",
                  "receiverAddress": "عدن",
                  "items": [
                    { "desc": "كيس فيه فلتر سيارة", "qty": 1, "price": 50 }
                  ],
                  "grandTotal": 50,
                  "paymentStatus": "مدفوع",
                  "branch": "فرع عجمان",
                  "createdBy": "محمود",
                  "createdAt": "2026-11-11 09:00",
                  "auditLog": [{ "action": "إنشاء الفاتورة", "user": "محمود", "time": "2026-11-11 09:00" }]
                }
            ],
            vouchers: [],
            debtInvoices: [],
            transitVisas: [],
            nextTicketNo: 141,
            nextCargoNo: 158,
            nextDebtInvNo: 2,
            nextTransitNo: 1
        };

        const translations = {
            ar: {
                htmlDir: 'rtl', htmlLang: 'ar',
                pageTitle: 'شركة وادي بناء للنقل الدولي | لوحة التحكم والنظام الموحد',
                lgTitle: 'تسجيل الدخول للنظام الموحد',
                lgSub: 'أدخل بيانات الحساب المعتمدة للوصول للوحة التحكم',
                lgUserLbl: 'اسم المستخدم', lgPassLbl: 'كلمة المرور', lgBtn: 'دخول النظام',
                headTitle: 'شركة وادي بناء للنقل الدولي', headSub: 'النظام الموحد الشامل (Firebase v13.2.0)',
                btnBackup: 'نسخة JSON', btnBackupPDF: 'نسخة احتياطية PDF', btnRestore: 'استرجاع JSON', btnRestorePDF: 'استعادة من PDF', btnLogout: 'خروج',
                tDashboard: 'لوحة التحكم', tPassengers: 'التذاكر والركاب', tCargo: 'فواتير الشحن', tFin: 'الإدارة المالية',
                searchPh: 'بحث ذكي: رقم البوليصة، اسم العميل، أو الصنف...', btnResetSearch: 'إلغاء',
                lblStat1: 'إجمالي حجوزات الركاب', lblStat3: 'إجمالي المصروفات العامة', lblStat4: 'صافي رصيد الصندوق العام',
                lblChart1: 'مقارنة الإيرادات والمصروفات المالية', lblChart2: 'نسب حالات سداد الفواتير والتذاكر'
            },
            en: {
                htmlDir: 'ltr', htmlLang: 'en',
                pageTitle: 'Wadi Bina Overland Transport | Unified System & Dashboard',
                lgTitle: 'Unified System Login',
                lgSub: 'Enter approved credentials to access the control panel',
                lgUserLbl: 'Username', lgPassLbl: 'Password', lgBtn: 'Login',
                headTitle: 'Wadi Bina Overland Transport', headSub: 'Comprehensive Unified System (Firebase v13.2.0)',
                btnBackup: 'JSON Backup', btnBackupPDF: 'PDF Backup', btnRestore: 'Restore JSON', btnRestorePDF: 'Restore PDF', btnLogout: 'Logout',
                tDashboard: 'Dashboard', tPassengers: 'Tickets & Passengers', tCargo: 'Cargo Invoices', tFin: 'Financial Management',
                searchPh: 'Smart search: Policy No, Client name, Item...', btnResetSearch: 'Reset',
                lblStat1: 'Total Passenger Bookings', lblStat3: 'Total General Expenses', lblStat4: 'Net Cash Box Balance',
                lblChart1: 'Revenue vs Expenses Comparison', lblChart2: 'Invoices & Tickets Payment Status Ratio'
            }
        };

        // ================= دوال التحقق من الصلاحيات =================
        function isMahmoud() {
            if (!currentUser) return false;
            return String(currentUser.username || '').trim() === 'محمود';
        }

        function isMahmoudOrGeneralManager() {
            if (!currentUser) return false;
            return isMahmoud() || currentUser.role === 'مدير عام';
        }

        function canModifyFinancialsOrAccounts() {
            if (!currentUser) return false;
            return isMahmoudOrGeneralManager() || currentUser.role === 'محاسب';
        }

        function isUserAtTripDestinationBranch(trip) {
            if (!currentUser || !trip) return false;
            const userBranch = currentUser.branch || '';
            const r = trip.route || '';
            if (r.includes('لليمن') && !r.startsWith('من اليمن')) {
                return userBranch === 'فرع اليمن';
            }
            if (r.includes('للامارات')) {
                return userBranch === 'فرع عجمان' || userBranch === 'فرع ابوظبي';
            }
            if (r.includes('لعمان')) {
                return userBranch === 'فرع عمان';
            }
            return false;
        }

        function canUserViewDepartedTripRecord(trip) {
            if (!currentUser || !trip) return false;
            if (canModifyFinancialsOrAccounts()) return true;
            return isUserAtTripDestinationBranch(trip);
        }

        function getCurrentUserName() {
            return currentUser ? currentUser.username : 'النظام';
        }

        function getFormattedDateTime() {
            const now = new Date();
            const yyyy = now.getFullYear();
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            const dd = String(now.getDate()).padStart(2, '0');
            const hh = String(now.getHours()).padStart(2, '0');
            const min = String(now.getMinutes()).padStart(2, '0');
            return `${yyyy}-${mm}-${dd} ${hh}:${min}`;
        }

        function renderAuditLogIntoBox(auditLog, createdBy, createdAt, containerId) {
            const container = document.getElementById(containerId);
            if (!container) return;
            container.innerHTML = '';
            if (auditLog && auditLog.length > 0) {
                auditLog.forEach(log => {
                    container.innerHTML += `<div>• <strong>${log.action}</strong> بواسطة (<span class="text-gold">${log.user}</span>) في تاريخ ووقت: <span class="text-amber-300 font-bold">${log.time}</span></div>`;
                });
            } else {
                container.innerHTML = `<div>• تم الإنشاء بواسطة (<span class="text-gold">${createdBy || 'النظام'}</span>) في ${createdAt || 'غير محدد'}</div>`;
            }
        }

        function formatPhoneForWhatsApp(phoneStr) {
            if(!phoneStr) return '';
            let cleaned = phoneStr.replace(/\D/g, '');
            if (cleaned.startsWith('05') && cleaned.length === 10) {
                cleaned = '971' + cleaned.substring(1);
            } else if (cleaned.length === 9 && (cleaned.startsWith('77') || cleaned.startsWith('78') || cleaned.startsWith('73') || cleaned.startsWith('71') || cleaned.startsWith('70'))) {
                cleaned = '967' + cleaned;
            } else if (cleaned.startsWith('07') && cleaned.length === 10) {
                cleaned = '967' + cleaned.substring(1);
            }
            return cleaned;
        }

        function getDirectDownloadLink(type, id) {
            const baseUrl = window.location.href.split('?')[0].split('#')[0];
            return `${baseUrl}?dl=${type}&id=${encodeURIComponent(id)}`;
        }

        function sendTicketViaWhatsApp() {
            if(!currentPreviewTicket) return;
            const tkt = currentPreviewTicket;
            const targetPhone = formatPhoneForWhatsApp(tkt.phone);
            if(!targetPhone) { alert('عذراً، رقم هاتف الراكب غير مسجل أو غير صحيح!'); return; }

            const downloadUrl = getDirectDownloadLink('ticket', tkt.id);
            const msgText = `شركة وادي بنا ترحب بكم\n${downloadUrl}`;

            window.open(`https://wa.me/${targetPhone}?text=${encodeURIComponent(msgText)}`, '_blank');
        }

        function sendCargoViaWhatsApp() {
            if(!currentPreviewCargo) return;
            const cargo = currentPreviewCargo;
            const targetPhone = formatPhoneForWhatsApp(cargo.senderPhone);
            if(!targetPhone) { alert('عذراً، رقم هاتف المرسل غير مسجل أو غير صحيح!'); return; }

            const downloadUrl = getDirectDownloadLink('cargo', cargo.id);
            const msgText = `شركة وادي بنا ترحب بكم\n${downloadUrl}`;

            window.open(`https://wa.me/${targetPhone}?text=${encodeURIComponent(msgText)}`, '_blank');
        }

        function downloadTicketImageWithWhatsAppPrompt() {
            if(!currentPreviewTicket) return;
            downloadCapturedImage('ticketCaptureArea', 'WadiBina_Ticket_');
            setTimeout(() => {
                if(confirm('تم تحميل صورة التذكرة بنجاح.\nهل تريد فتح الواتساب لإرسالها للراكب الآن؟')) {
                    sendTicketViaWhatsApp();
                }
            }, 800);
        }

        function downloadCargoImageWithWhatsAppPrompt() {
            if(!currentPreviewCargo) return;
            downloadCapturedImage('cargoCaptureArea', 'WadiBina_CargoInvoice_');
            setTimeout(() => {
                if(confirm('تم تحميل صورة فاتورة الشحن بنجاح.\nهل تريد فتح الواتساب لإرسالها للمرسل الآن؟')) {
                    sendCargoViaWhatsApp();
                }
            }, 800);
        }

        function toggleLanguage() {
            currentLang = currentLang === 'ar' ? 'en' : 'ar';
            localStorage.setItem('WADI_BINA_LANG', currentLang);
            applyLanguage();
        }

        function applyLanguage() {
            const t = translations[currentLang];
            document.getElementById('htmlRoot').setAttribute('dir', t.htmlDir);
            document.getElementById('htmlRoot').setAttribute('lang', t.htmlLang);
            document.getElementById('pageTitle').innerText = t.pageTitle;
            
            for (let key in t) {
                const el = document.getElementById(key);
                if (el) {
                    if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
                        if (el.placeholder) el.placeholder = t[key];
                    } else if (key === 'btnLogout') {
                        el.innerHTML = `<i class="fa-solid fa-right-from-bracket"></i> ${t[key]}`;
                    } else {
                        el.innerText = t[key];
                    }
                }
            }
            document.getElementById('langToggleBtn').innerHTML = currentLang === 'ar' ? '<i class="fa-solid fa-globe"></i> English' : '<i class="fa-solid fa-globe"></i> العربية';
            refreshUI();
        }

        function handleLogin(e) {
            e.preventDefault();
            const uInput = document.getElementById('loginUser').value.trim();
            const pInput = document.getElementById('loginPass').value.trim();
            let users = JSON.parse(localStorage.getItem('WADI_BINA_USERS')) || DEFAULT_USERS;
            const found = users.find(u => u.username === uInput && u.password === pInput);
            if(found) {
                currentUser = found;
                localStorage.setItem('WADI_BINA_USER', JSON.stringify(currentUser));
                document.getElementById('loginOverlay').style.display = 'none';
                updateUserBadge();
                initSync();
            } else { alert('بيانات الدخول غير صحيحة!'); }
        }

        function handleLogout() { localStorage.removeItem('WADI_BINA_USER'); location.reload(); }
        
        function updateUserBadge() {
            if(currentUser) {
                document.getElementById('userInfoBadge').innerText = `${currentUser.username} (${currentUser.role} - ${currentUser.branch || 'فرع عجمان'})`;
                document.getElementById('loginOverlay').style.display = 'none';
                
                const privileged = canModifyFinancialsOrAccounts();
                const restrictedTabs = ['tab-drivers', 'tab-financials', 'tab-salaries', 'tab-users'];
                
                restrictedTabs.forEach(tId => {
                    const el = document.getElementById(tId);
                    if (el) {
                        if (privileged) el.classList.remove('hidden');
                        else el.classList.add('hidden');
                    }
                });

                if (privileged || currentUser.role === 'مدير' || currentUser.role === 'مدير فرع') {
                    document.getElementById('managerBranchFilterContainer').classList.remove('hidden');
                } else {
                    document.getElementById('managerBranchFilterContainer').classList.add('hidden');
                }

                // إظهار أو إخفاء نموذج إنشاء/تعديل الرحلة حسب صلاحية محمود أو المدير العام
                const tripFormBox = document.getElementById('tripForm');
                if (tripFormBox) {
                    const parentCard = tripFormBox.closest('.bg-cardbg');
                    if (parentCard) {
                        if (isMahmoudOrGeneralManager()) parentCard.classList.remove('hidden');
                        else parentCard.classList.add('hidden');
                    }
                }

                const restrictedModules = ['drivers', 'financials', 'salaries', 'users'];
                if (!privileged && restrictedModules.includes(currentTab)) {
                    switchTab('dashboard');
                }
            } else { 
                document.getElementById('loginOverlay').style.display = 'flex'; 
            }
        }

        function openChangePasswordModal() {
            document.getElementById('newPassInput').value = '';
            document.getElementById('changePassModal').classList.remove('hidden');
        }

        function handleUserChangePassword(e) {
            e.preventDefault();
            const newPass = document.getElementById('newPassInput').value.trim();
            if(!newPass) return;

            let users = JSON.parse(localStorage.getItem('WADI_BINA_USERS')) || DEFAULT_USERS;
            const userObj = users.find(u => u.username === currentUser.username);
            if(userObj) {
                userObj.password = newPass;
            } else {
                currentUser.password = newPass;
                users.push(currentUser);
            }
            localStorage.setItem('WADI_BINA_USERS', JSON.stringify(users));
            currentUser.password = newPass;
            localStorage.setItem('WADI_BINA_USER', JSON.stringify(currentUser));
            
            if(useFirebase && rtdb) { set(ref(rtdb, 'systemUsers'), users); }
            alert('تم تغيير كلمة المرور بنجاح!');
            closeModal('changePassModal');
        }

        function calculateNextSequenceNumbers() {
            if(db.passengers && db.passengers.length > 0) {
                let maxTkt = 0;
                db.passengers.forEach(p => {
                    let val = parseInt(p.id) || 0;
                    if(val > maxTkt) maxTkt = val;
                    if (p.extraPassengers && Array.isArray(p.extraPassengers)) {
                        p.extraPassengers.forEach(ex => {
                            let exVal = parseInt(ex.ticketNo) || 0;
                            if (exVal > maxTkt) maxTkt = exVal;
                        });
                    }
                });
                db.nextTicketNo = maxTkt >= 115 ? maxTkt + 1 : 115;
            } else {
                db.nextTicketNo = 115;
            }

            if(db.cargo && db.cargo.length > 0) {
                let maxCargo = 0;
                db.cargo.forEach(c => {
                    let val = parseInt(c.id) || 0;
                    if(val > maxCargo) maxCargo = val;
                });
                db.nextCargoNo = maxCargo >= 158 ? maxCargo + 1 : 158;
            } else {
                db.nextCargoNo = 158;
            }

            if(db.debtInvoices && db.debtInvoices.length > 0) {
                let maxDebt = 0;
                db.debtInvoices.forEach(d => {
                    let val = parseInt(d.id) || 0;
                    if(val > maxDebt) maxDebt = val;
                });
                db.nextDebtInvNo = maxDebt + 1;
            } else {
                db.nextDebtInvNo = 1;
            }

            const tktInput = document.getElementById('passTicketNo');
            if(tktInput && !document.getElementById('passEditId').value) tktInput.value = db.nextTicketNo;

            const cargoInput = document.getElementById('cargoInvNo');
            if(cargoInput && !document.getElementById('cargoEditId').value) cargoInput.value = db.nextCargoNo;

            if(db.transitVisas && db.transitVisas.length > 0) {
                let maxTransit = 0;
                db.transitVisas.forEach(t => {
                    let val = parseInt(t.id) || 0;
                    if(val > maxTransit) maxTransit = val;
                });
                db.nextTransitNo = maxTransit + 1;
            } else {
                db.nextTransitNo = 1;
            }

            const debtInput = document.getElementById('debtInvNo');
            if(debtInput) debtInput.value = db.nextDebtInvNo;

            const transitInput = document.getElementById('transitInvNo');
            if(transitInput && !document.getElementById('transitEditId').value) {
                transitInput.value = db.nextTransitNo;
            }
        }

        function validateAndRepairDB() {
            let fixed = false;
            if(!db.trips || !Array.isArray(db.trips)) { db.trips = []; fixed = true; }
            if(!db.drivers || !Array.isArray(db.drivers)) { db.drivers = []; fixed = true; }
            if(!db.employees || !Array.isArray(db.employees)) { db.employees = []; fixed = true; }
            if(!db.passengers || !Array.isArray(db.passengers)) { db.passengers = []; fixed = true; }
            if(!db.cargo || !Array.isArray(db.cargo)) { db.cargo = []; fixed = true; }
            if(!db.vouchers || !Array.isArray(db.vouchers)) { db.vouchers = []; fixed = true; }
            if(!db.debtInvoices || !Array.isArray(db.debtInvoices)) { db.debtInvoices = []; fixed = true; }
            if(!db.transitVisas || !Array.isArray(db.transitVisas)) { db.transitVisas = []; fixed = true; }
            
            db.passengers.forEach(p => {
                if(!p.createdAt) { p.createdAt = p.date ? p.date + ' 09:00' : '2026-11-01 09:00'; fixed = true; }
                if(!p.auditLog) { p.auditLog = [{action: 'إنشاء التذكرة', user: p.createdBy || 'محمود', time: p.createdAt}]; fixed = true; }
                if (p.extraPassengers && Array.isArray(p.extraPassengers)) {
                    let baseNum = parseInt(p.id) || 0;
                    p.extraPassengers.forEach((ex, i) => {
                        if (!ex.ticketNo) {
                            ex.ticketNo = baseNum ? String(baseNum + i + 1) : `${p.id}-${i + 1}`;
                            fixed = true;
                        }
                    });
                }
            });

            db.cargo.forEach(c => {
                if(!c.createdAt) { c.createdAt = c.date ? c.date + ' 09:00' : '2026-11-01 09:00'; fixed = true; }
                if(!c.auditLog) { c.auditLog = [{action: 'إنشاء الفاتورة', user: c.createdBy || 'محمود', time: c.createdAt}]; fixed = true; }
            });

            db.debtInvoices.forEach(d => {
                if(!d.createdAt) { d.createdAt = d.date ? d.date + ' 09:00' : '2026-11-01 09:00'; fixed = true; }
                if(!d.auditLog) { d.auditLog = [{action: 'إنشاء الفاتورة الآجلة', user: d.createdBy || 'محمود', time: d.createdAt}]; fixed = true; }
            });

            db.drivers.forEach(dr => {
                if(!dr.createdAt) { dr.createdAt = dr.date ? dr.date + ' 09:00' : '2026-11-01 09:00'; fixed = true; }
                if(!dr.auditLog) { dr.auditLog = [{action: 'إنشاء حساب السائق', user: dr.createdBy || 'محمود', time: dr.createdAt}]; fixed = true; }
            });

            calculateNextSequenceNumbers();
            if(fixed) { saveDB(); }
        }

        let isSyncListenerAttached = false;
        let isFirebaseInitialized = false;
        let hasPendingOfflineWrites = false;
        let isApplyingRemote = false;

        function sanitizeForFirebase(obj) {
            return JSON.parse(JSON.stringify(obj, (key, value) => value === undefined ? null : value));
        }

        function normalizeArray(val) {
            if (!val) return [];
            if (Array.isArray(val)) return val.filter(item => item !== null && item !== undefined);
            if (typeof val === 'object') return Object.values(val).filter(item => item !== null && item !== undefined);
            return [];
        }

        function applyRemoteSnapshot(val) {
            if (!val || isApplyingRemote) return;
            isApplyingRemote = true;
            try {
                db = {
                    trips: normalizeArray(val.trips),
                    drivers: normalizeArray(val.drivers),
                    employees: normalizeArray(val.employees),
                    passengers: normalizeArray(val.passengers),
                    cargo: normalizeArray(val.cargo),
                    vouchers: normalizeArray(val.vouchers),
                    debtInvoices: normalizeArray(val.debtInvoices),
                    transitVisas: normalizeArray(val.transitVisas),
                    nextTicketNo: val.nextTicketNo || 141,
                    nextCargoNo: val.nextCargoNo || 158,
                    nextDebtInvNo: val.nextDebtInvNo || 2,
                    nextTransitNo: val.nextTransitNo || 1,
                    _lastUpdated: val._lastUpdated || Date.now()
                };
                validateAndRepairDB();
                localStorage.setItem('WADI_BINA_UNIFIED_DB', JSON.stringify(db));
                refreshUI();
                checkAutoDownloadFromUrl();
            } finally {
                isApplyingRemote = false;
            }
        }

        function pushLocalToFirebase() {
            if (!useFirebase || !rtdb || !navigator.onLine) {
                hasPendingOfflineWrites = true;
                return Promise.resolve(false);
            }
            const cleanPayload = sanitizeForFirebase(db);
            return set(ref(rtdb, 'systemUnifiedData'), cleanPayload)
                .then(() => {
                    hasPendingOfflineWrites = false;
                    return true;
                })
                .catch(err => {
                    console.error("Sync push error:", err);
                    hasPendingOfflineWrites = true;
                    return false;
                });
        }

        function forcePullFromFirebase() {
            if (!useFirebase || !rtdb || !navigator.onLine) return;
            if (hasPendingOfflineWrites) {
                pushLocalToFirebase();
                return;
            }
            get(ref(rtdb, 'systemUnifiedData')).then((snapshot) => {
                if (snapshot.exists()) {
                    const remoteVal = snapshot.val();
                    const remoteTs = remoteVal._lastUpdated || 0;
                    const localTs = db._lastUpdated || 0;
                    if (remoteTs >= localTs || !localTs) {
                        applyRemoteSnapshot(remoteVal);
                    } else {
                        pushLocalToFirebase();
                    }
                }
            }).catch(err => console.warn("Force pull error:", err));
        }

        function initSync() {
            if (!useFirebase || !rtdb) {
                loadFromLocal();
                return;
            }
            if (isFirebaseInitialized) {
                forcePullFromFirebase();
                return;
            }
            isFirebaseInitialized = true;

            onValue(ref(rtdb, '.info/connected'), (snap) => {
                if (snap.val() === true) {
                    if (hasPendingOfflineWrites) {
                        pushLocalToFirebase();
                    } else {
                        forcePullFromFirebase();
                    }
                }
            });

            onValue(ref(rtdb, 'systemUsers'), (snapshot) => {
                const val = snapshot.val();
                if (val) {
                    localStorage.setItem('WADI_BINA_USERS', JSON.stringify(normalizeArray(val)));
                    if (currentTab === 'users' && canModifyFinancialsOrAccounts()) renderUsersTable();
                } else {
                    set(ref(rtdb, 'systemUsers'), sanitizeForFirebase(DEFAULT_USERS));
                }
            }, (error) => {
                console.warn("Users sync error:", error);
            });

            onValue(ref(rtdb, 'systemUnifiedData'), (snapshot) => {
                const val = snapshot.val();
                if (val) {
                    if (hasPendingOfflineWrites) {
                        pushLocalToFirebase();
                    } else {
                        applyRemoteSnapshot(val);
                    }
                } else {
                    pushLocalToFirebase();
                    refreshUI();
                }
            }, (error) => {
                console.error("Firebase Sync Error:", error);
                loadFromLocal();
            });

            if (!isSyncListenerAttached) {
                isSyncListenerAttached = true;
                document.addEventListener("visibilitychange", () => {
                    if (!document.hidden) forcePullFromFirebase();
                });
                window.addEventListener("focus", () => forcePullFromFirebase());
                window.addEventListener("online", () => {
                    if (hasPendingOfflineWrites) {
                        pushLocalToFirebase();
                    } else {
                        forcePullFromFirebase();
                    }
                });
                window.addEventListener("storage", (e) => {
                    if (e.key === 'WADI_BINA_UNIFIED_DB' && e.newValue) {
                        try {
                            db = JSON.parse(e.newValue);
                            refreshUI();
                        } catch (err) {}
                    }
                });
            }
        }

        function loadFromLocal() {
            const local = localStorage.getItem('WADI_BINA_UNIFIED_DB');
            if (local) {
                try {
                    db = JSON.parse(local);
                    validateAndRepairDB();
                } catch (e) {}
            } else {
                validateAndRepairDB();
            }
            refreshUI();
        }

        function saveDB(forceImmediate = false) {
            if (isApplyingRemote && !forceImmediate && !isMahmoud()) return;
            calculateNextSequenceNumbers();
            db._lastUpdated = Date.now();
            if (isMahmoud()) {
                db._lastMahmoudOverride = Date.now();
            }
            localStorage.setItem('WADI_BINA_UNIFIED_DB', JSON.stringify(db));
            hasPendingOfflineWrites = true;
            pushLocalToFirebase();
        }

        let forcedDeviceMode = localStorage.getItem('WADI_BINA_DEVICE_MODE') || 'auto';

        function detectAndApplyDeviceLayout() {
            const root = document.getElementById('htmlRoot');
            const label = document.getElementById('deviceModeLabel');
            const btn = document.getElementById('deviceModeBtn');
            const isMobileUA = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
            const isSmallScreen = window.innerWidth <= 820;
            const useMobile = forcedDeviceMode === 'mobile' || (forcedDeviceMode === 'auto' && (isMobileUA || isSmallScreen));

            if (useMobile) {
                root.classList.add('device-mobile');
                root.classList.remove('device-desktop');
                if (label) label.innerText = 'وضع الأندرويد';
                if (btn) btn.innerHTML = '<i class="fa-brands fa-android"></i> <span id="deviceModeLabel">وضع الأندرويد</span>';
            } else {
                root.classList.add('device-desktop');
                root.classList.remove('device-mobile');
                if (label) label.innerText = 'وضع الديسك توب';
                if (btn) btn.innerHTML = '<i class="fa-solid fa-desktop"></i> <span id="deviceModeLabel">وضع الديسك توب</span>';
            }
        }

        function toggleDeviceLayoutMode() {
            const root = document.getElementById('htmlRoot');
            forcedDeviceMode = root.classList.contains('device-mobile') ? 'desktop' : 'mobile';
            localStorage.setItem('WADI_BINA_DEVICE_MODE', forcedDeviceMode);
            detectAndApplyDeviceLayout();
        }

        window.addEventListener('resize', () => {
            if (forcedDeviceMode === 'auto') detectAndApplyDeviceLayout();
        });

        function toggleSidebar() {
            const sidebar = document.getElementById('appSidebar');
            const wrapper = document.getElementById('mainContentWrapper');
            const overlay = document.getElementById('sidebarOverlay');
            
            if (window.innerWidth >= 1024) {
                sidebar.classList.toggle('collapsed');
                wrapper.style.marginRight = sidebar.classList.contains('collapsed') ? '0px' : '256px';
            } else {
                sidebar.classList.toggle('mobile-open');
                overlay.classList.toggle('hidden', !sidebar.classList.contains('mobile-open'));
            }
        }

        window.onload = function() {
            detectAndApplyDeviceLayout();
            loadFromLocal();
            updateUserBadge();
            applyLanguage();
            const todayStr = new Date().toISOString().split('T')[0];
            document.getElementById('passDate').value = todayStr;
            document.getElementById('drvDate').value = todayStr;
            document.getElementById('vDate').value = todayStr;
            document.getElementById('debtInvDate').value = todayStr;
            document.getElementById('advDate').value = todayStr;
            if (document.getElementById('dailyCloseDate')) document.getElementById('dailyCloseDate').value = todayStr;
            calculateNextSequenceNumbers();
            onPassengerCountChanged();
            updateReportingTimeAutomatically();
            addCargoItemRow();
            buildDriverItemsRows();
            const urlParams = new URLSearchParams(window.location.search);
            if(currentUser || (urlParams.get('dl') && urlParams.get('id'))) initSync();
            checkAutoDownloadFromUrl();
        };

        let autoDownloadHandled = false;
        function checkAutoDownloadFromUrl() {
            if (autoDownloadHandled) return;
            const params = new URLSearchParams(window.location.search);
            const dlType = params.get('dl');
            const dlId = params.get('id');
            if (!dlType || !dlId) return;

            if (dlType === 'ticket') {
                const tkt = (db.passengers || []).find(x => String(x.id) === String(dlId));
                if (tkt) {
                    autoDownloadHandled = true;
                    document.getElementById('loginOverlay').style.display = 'none';
                    previewTicketImage(tkt.id);
                    setTimeout(() => {
                        downloadCapturedImage('ticketCaptureArea', 'WadiBina_Ticket_');
                    }, 700);
                }
            } else if (dlType === 'cargo') {
                const crg = (db.cargo || []).find(x => String(x.id) === String(dlId));
                if (crg) {
                    autoDownloadHandled = true;
                    document.getElementById('loginOverlay').style.display = 'none';
                    previewCargoImage(crg.id);
                    setTimeout(() => {
                        downloadCapturedImage('cargoCaptureArea', 'WadiBina_CargoInvoice_');
                    }, 700);
                }
            }
        }

        function switchTab(tabId) {
            const restrictedModules = ['drivers', 'financials', 'salaries', 'users'];
            if (restrictedModules.includes(tabId) && !canModifyFinancialsOrAccounts()) {
                alert('عذراً، هذا القسم مخصص للمستخدم محمود، المدير العام، والمحاسب فقط!');
                return;
            }
            currentTab = tabId;
            document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
            document.getElementById(`module-${tabId}`).classList.remove('hidden');
            document.querySelectorAll('.tab-btn').forEach(btn => {
                const isHidden = btn.classList.contains('hidden');
                btn.className = `tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition bg-zinc-800/80 text-zinc-300 hover:text-gold hover:bg-zinc-800 text-right ${isHidden ? 'hidden' : ''}`;
            });
            const activeBtn = document.getElementById(`tab-${tabId}`);
            if (activeBtn) {
                activeBtn.className = "tab-btn w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-xs font-bold transition gold-gradient-bg text-black shadow text-right";
            }
            refreshUI();
        }

        function switchFinancialSubTab(subId) {
            if (!canModifyFinancialsOrAccounts()) {
                alert('عذراً، التعديل في الحسابات مسموح فقط لمحمود، المدير العام، أو المحاسب!');
                return;
            }
            if(subId === 'create-debt-inv') {
                calculateNextSequenceNumbers();
                document.getElementById('fin-sub-debts').classList.add('hidden');
                document.getElementById('fin-sub-create-debt-inv').classList.remove('hidden');
            } else {
                document.getElementById('fin-sub-debts').classList.remove('hidden');
                document.getElementById('fin-sub-create-debt-inv').classList.add('hidden');
            }
        }

        function refreshUI() {
            handleGlobalSearch();
            renderDashboardData();
            renderTripsTable();
            renderDriversTable();
            renderEmployeesSalaryTable();
            populateAdvanceEmployeesDropdown();
            renderFinancialLog();
            renderTransitTable();
            populateTripsDropdown();
            if(currentTab === 'financials') {
                renderFinancials();
                renderVouchersTable();
                renderDebtInvoicesTable();
            }
            if(currentTab === 'users' && canModifyFinancialsOrAccounts()) {
                renderUsersTable();
            }
        }

        let finBarChartInstance = null;
        let payPieChartInstance = null;

        function getFilteredData(list) {
            if(!currentUser) return list;
            if(!canModifyFinancialsOrAccounts() && currentUser.role !== 'مدير') {
                const userBranch = currentUser.branch || 'فرع عجمان';
                return list.filter(item => {
                    if (item.tripId) {
                        const trip = (db.trips || []).find(t => String(t.id) === String(item.tripId));
                        if (trip && trip.status === 'غادرت الرحلة' && isUserAtTripDestinationBranch(trip)) {
                            return true;
                        }
                    }
                    return item.branch === userBranch;
                });
            }
            const branchSelect = document.getElementById('selectedManagerBranch');
            const selectedBranch = branchSelect ? branchSelect.value : 'ALL';
            if(selectedBranch === 'ALL') return list;
            return list.filter(item => item.branch === selectedBranch);
        }

        function renderDashboardData() {
            const filteredPass = getFilteredData(db.passengers);
            const filteredCargo = getFilteredData(db.cargo);
            const filteredVouchers = getFilteredData(db.vouchers);
            const filteredDrivers = getFilteredData(db.drivers);

            const totalPassengersCount = filteredPass.length;
            const totalCargoRev = filteredCargo.filter(c => c.paymentStatus === 'مدفوع').reduce((s, c) => s + c.grandTotal, 0);
            const totalTicketRev = filteredPass.filter(p => p.payMethod === 'مدفوع').reduce((s, p) => s + (p.fare || 0), 0);
            const totalTransitRev = getFilteredData(db.transitVisas || []).filter(t => t.paymentStatus === 'تم الدفع والاصدار').reduce((s, t) => s + (t.amount || 0), 0);
            
            const totalDriversExp = filteredDrivers.reduce((s, d) => s + (d.totalExpenses || 0), 0);
            const totalVoucherExp = filteredVouchers.filter(v => v.type === 'صرف').reduce((s, v) => s + v.amount, 0);
            const totalExpenses = totalDriversExp + totalVoucherExp;
            
            const totalVoucherRec = filteredVouchers.filter(v => v.type === 'قبض').reduce((s, v) => s + v.amount, 0);
            const netBox = (totalTicketRev + totalCargoRev + totalTransitRev + totalVoucherRec) - totalExpenses;

            document.getElementById('dashTotalPassengers').innerText = totalPassengersCount;
            document.getElementById('dashTotalDriversExp').innerText = `${totalDriversExp} AED`;
            document.getElementById('dashTotalExpenses').innerText = `${totalExpenses} AED`;
            document.getElementById('dashNetProfit').innerText = `${netBox} AED`;

            const ctxBar = document.getElementById('financialBarChart');
            if (ctxBar) {
                if(finBarChartInstance) finBarChartInstance.destroy();
                finBarChartInstance = new Chart(ctxBar.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: ['تذاكر مدفوعة', 'شحن مدفوع', 'المصروفات', 'الصندوق'],
                        datasets: [{
                            label: 'المبلغ (درهم)',
                            data: [totalTicketRev, totalCargoRev, totalExpenses, netBox],
                            backgroundColor: ['#D4AF37', '#10b981', '#ef4444', '#f59e0b'],
                            borderRadius: 8
                        }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
                });
            }

            const paidCount = filteredPass.filter(p => p.payMethod === 'مدفوع').length + filteredCargo.filter(c => c.paymentStatus === 'مدفوع').length;
            const unpaidCount = (filteredPass.length + filteredCargo.length) - paidCount;

            const ctxPie = document.getElementById('paymentStatusPieChart');
            if (ctxPie) {
                if(payPieChartInstance) payPieChartInstance.destroy();
                payPieChartInstance = new Chart(ctxPie.getContext('2d'), {
                    type: 'doughnut',
                    data: {
                        labels: ['مدفوع', 'آجل / غير مدفوع'],
                        datasets: [{ data: [paidCount, unpaidCount], backgroundColor: ['#10b981', '#f59e0b'], borderWidth: 0 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
                });
            }
        }

        // ================= إدارة الرواتب والموظفين والسلفيات =================
        function onEmpRoleTypeChange() {
            const roleType = document.getElementById('empRoleType').value;
            const rateLbl = document.getElementById('empBaseRateLabel');
            const unitsLbl = document.getElementById('empWorkUnitsLabel');
            const rateInput = document.getElementById('empBaseRate');

            if (roleType === 'سائق') {
                rateLbl.innerText = 'أجر الرحلة الواحدة (درهم) *';
                unitsLbl.innerText = 'عدد الرحلات المستحقة *';
                if (!document.getElementById('empEditId').value) rateInput.value = 2000;
            } else {
                rateLbl.innerText = 'المرتب الشهري الأساسي (درهم) *';
                unitsLbl.innerText = 'عدد الأشهر المستحقة *';
                if (!document.getElementById('empEditId').value) rateInput.value = 3000;
            }
        }

        function handleSaveEmployee(e) {
            e.preventDefault();
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بالتعديل في الحسابات والرواتب!'); return; }
            if (!db.employees) db.employees = [];
            const editId = document.getElementById('empEditId').value;
            const name = document.getElementById('empName').value.trim();
            const roleType = document.getElementById('empRoleType').value;
            const baseRate = parseFloat(document.getElementById('empBaseRate').value) || 0;
            const workUnits = parseFloat(document.getElementById('empWorkUnits').value) || 0;
            const nowStr = getFormattedDateTime();
            const author = getCurrentUserName();

            if (editId) {
                const idx = db.employees.findIndex(x => x.id === editId);
                if (idx !== -1) {
                    let emp = db.employees[idx];
                    emp.name = name;
                    emp.roleType = roleType;
                    emp.baseRate = baseRate;
                    emp.workUnits = workUnits;
                    if (!emp.auditLog) emp.auditLog = [{action: 'إنشاء السجل', user: emp.createdBy || author, time: emp.createdAt || nowStr}];
                    emp.auditLog.push({action: 'تعديل بيانات الموظف/السائق', user: author, time: nowStr});
                }
                alert('تم تحديث بيانات الموظف / السائق بنجاح!');
                resetEmployeeForm();
            } else {
                const newEmp = {
                    id: 'emp_' + Date.now(),
                    name: name,
                    roleType: roleType,
                    baseRate: baseRate,
                    workUnits: workUnits,
                    advances: 0,
                    branch: currentUser ? (currentUser.branch || 'فرع عجمان') : 'فرع عجمان',
                    createdBy: author,
                    createdAt: nowStr,
                    auditLog: [{action: 'إضافة موظف/سائق', user: author, time: nowStr}]
                };
                db.employees.unshift(newEmp);
                alert('تم إضافة الموظف / السائق بنجاح!');
                resetEmployeeForm();
            }
            saveDB();
            refreshUI();
        }

        function editEmployee(id) {
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بالتعديل في الحسابات والرواتب!'); return; }
            const emp = (db.employees || []).find(x => x.id === id);
            if (!emp) return;
            document.getElementById('empEditId').value = emp.id;
            document.getElementById('empName').value = emp.name;
            document.getElementById('empRoleType').value = emp.roleType;
            onEmpRoleTypeChange();
            document.getElementById('empBaseRate').value = emp.baseRate;
            document.getElementById('empWorkUnits').value = emp.workUnits;

            document.getElementById('empFormTitle').innerText = `تعديل بيانات: ${emp.name}`;
            document.getElementById('empSubmitBtn').innerText = 'حفظ التعديلات';
            document.getElementById('cancelEditEmpBtn').classList.remove('hidden');

            document.getElementById('empEditAuditBox').classList.remove('hidden');
            renderAuditLogIntoBox(emp.auditLog, emp.createdBy, emp.createdAt, 'empEditAuditList');
        }

        function resetEmployeeForm() {
            document.getElementById('employeeForm').reset();
            document.getElementById('empEditId').value = '';
            onEmpRoleTypeChange();
            document.getElementById('empFormTitle').innerText = 'إضافة موظف أو سائق جديد';
            document.getElementById('empSubmitBtn').innerText = 'حفظ بيانات الموظف / السائق';
            document.getElementById('cancelEditEmpBtn').classList.add('hidden');
            document.getElementById('empEditAuditBox').classList.add('hidden');
        }

        function deleteEmployee(idx) {
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بالحذف!'); return; }
            db.employees.splice(idx, 1);
            saveDB();
            refreshUI();
        }

        function populateAdvanceEmployeesDropdown() {
            const sel = document.getElementById('advEmpSelect');
            if (!sel) return;
            const currentVal = sel.value;
            sel.innerHTML = '<option value="">-- اختر الموظف أو السائق --</option>';
            const list = getFilteredData(db.employees || []);
            list.forEach(emp => {
                const opt = document.createElement('option');
                opt.value = emp.id;
                opt.textContent = `${emp.name} (${emp.roleType})`;
                sel.appendChild(opt);
            });
            if (currentVal) sel.value = currentVal;
        }

        function handleSaveAdvance(e) {
            e.preventDefault();
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بإصدار السلف!'); return; }
            const empId = document.getElementById('advEmpSelect').value;
            const amount = parseFloat(document.getElementById('advAmount').value) || 0;
            const date = document.getElementById('advDate').value || new Date().toISOString().split('T')[0];
            const note = document.getElementById('advNote').value.trim();

            if (!empId || amount <= 0) {
                alert('يرجى اختيار الموظف/السائق وإدخال مبلغ سلفة صحيح!');
                return;
            }

            const idx = (db.employees || []).findIndex(x => x.id === empId);
            if (idx === -1) return;

            const emp = db.employees[idx];
            emp.advances = (emp.advances || 0) + amount;

            const nowStr = getFormattedDateTime();
            const author = getCurrentUserName();
            if (!emp.auditLog) emp.auditLog = [];
            emp.auditLog.push({action: `صرف سلفة بقيمة ${amount} AED`, user: author, time: nowStr});

            const voucher = {
                id: Date.now().toString(),
                type: 'صرف',
                date: date,
                amount: amount,
                receiver: emp.name,
                desc: `سند سلفة (${emp.roleType}) ${note ? '- ' + note : ''}`,
                user: author,
                createdBy: author,
                branch: emp.branch || (currentUser ? currentUser.branch : 'فرع عجمان')
            };
            db.vouchers.unshift(voucher);

            saveDB();
            document.getElementById('advanceForm').reset();
            document.getElementById('advDate').value = new Date().toISOString().split('T')[0];
            refreshUI();
            alert(`تم إصدار سند سلفة بقيمة ${amount} AED باسم (${emp.name}) وتم خصمها من حسابه تلقائياً!`);
        }

        function handleCashReceiptForEmployee(empId) {
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بصرف الرواتب!'); return; }
            const idx = (db.employees || []).findIndex(x => x.id === empId);
            if (idx === -1) return;

            const emp = db.employees[idx];
            const gross = (emp.baseRate || 0) * (emp.workUnits || 0);
            const advances = emp.advances || 0;
            const netPayable = gross - advances;

            if (netPayable <= 0) {
                alert(`لا يوجد رصيد موجب مستحق للصرف لـ (${emp.name}). الصافي الحالي: ${netPayable} AED`);
                return;
            }

            if (!confirm(`تأكيد استلام نقدي:\nسيتم تسجيل سند صرف رسمي بقيمة (${netPayable} AED) باسم (${emp.name}) وتصفير رصيد المستحقات والسلفيات. هل تريد المتابعة؟`)) {
                return;
            }

            const nowStr = getFormattedDateTime();
            const todayStr = new Date().toISOString().split('T')[0];
            const author = getCurrentUserName();

            const voucher = {
                id: Date.now().toString(),
                type: 'صرف',
                date: todayStr,
                amount: netPayable,
                receiver: emp.name,
                desc: emp.roleType === 'سائق'
                    ? `استلام نقدي مستحقات رحلات السائق (${emp.workUnits} رحلات بعد خصم سلف ${advances} AED)`
                    : `استلام نقدي راتب شهري للموظف (${emp.workUnits} شهر بعد خصم سلف ${advances} AED)`,
                user: author,
                createdBy: author,
                branch: emp.branch || (currentUser ? currentUser.branch : 'فرع عجمان')
            };
            db.vouchers.unshift(voucher);

            emp.workUnits = 0;
            emp.advances = 0;
            if (!emp.auditLog) emp.auditLog = [];
            emp.auditLog.push({action: `استلام نقدي وتسجيل سند صرف بقيمة ${netPayable} AED`, user: author, time: nowStr});

            saveDB();
            refreshUI();
            alert(`تم تسجيل سند صرف رسمي باسم (${emp.name}) بمبلغ ${netPayable} AED وتصفية حسابه بنجاح!`);
        }

        function renderEmployeesSalaryTable() {
            const tbody = document.querySelector('#employeesSalaryTable tbody');
            if (!tbody) return;
            tbody.innerHTML = '';

            const list = getFilteredData(db.employees || []);
            list.forEach(emp => {
                const realIdx = db.employees.findIndex(x => x.id === emp.id);
                const gross = (emp.baseRate || 0) * (emp.workUnits || 0);
                const advances = emp.advances || 0;
                const net = gross - advances;

                const roleBadge = emp.roleType === 'سائق'
                    ? `<span class="bg-amber-950 text-amber-300 px-2 py-0.5 rounded text-xs font-bold">🚌 سائق (بالرحلة)</span>`
                    : `<span class="bg-indigo-950 text-indigo-300 px-2 py-0.5 rounded text-xs font-bold">💼 موظف (شهري)</span>`;

                const unitText = emp.roleType === 'سائق' ? `${emp.workUnits} رحلة` : `${emp.workUnits} شهر`;

                tbody.insertRow().innerHTML = `
                    <td><strong>${emp.name}</strong></td>
                    <td>${roleBadge}</td>
                    <td>${emp.baseRate} AED</td>
                    <td class="font-bold text-indigo-300">${unitText}</td>
                    <td class="font-bold text-zinc-200">${gross} AED</td>
                    <td class="font-bold text-red-400">-${advances} AED</td>
                    <td class="font-black ${net >= 0 ? 'text-emerald-400' : 'text-red-500'}">${net} AED</td>
                    <td><span class="bg-zinc-800 text-zinc-300 px-2 py-0.5 rounded text-xs">${emp.branch || 'فرع عجمان'}</span></td>
                    <td class="space-x-1 space-x-reverse">
                        <button onclick="handleCashReceiptForEmployee('${emp.id}')" class="bg-emerald-600 hover:bg-emerald-500 text-white px-2.5 py-1 rounded text-xs font-bold shadow">
                            <i class="fa-solid fa-money-bill-wave ml-1"></i> استلام نقدي
                        </button>
                        <button onclick="editEmployee('${emp.id}')" class="bg-amber-600 text-black px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i></button>
                        <button onclick="deleteEmployee(${realIdx})" class="bg-red-900 text-white px-2 py-1 rounded text-xs"><i class="fa-solid fa-trash"></i></button>
                    </td>
                `;
            });
        }

        // ================= حسابات السائقين =================
        function buildDriverItemsRows(existingItems = null) {
            const container = document.getElementById('driverItemsRowsContainer');
            if(!container) return;
            container.innerHTML = '';
            standardDriverItems.forEach((desc, idx) => {
                let rohaVal = 0;
                let rajahVal = 0;
                let noteVal = '';
                if(existingItems && existingItems[idx]) {
                    rohaVal = existingItems[idx].roha || 0;
                    rajahVal = existingItems[idx].rajah || 0;
                    noteVal = existingItems[idx].note || '';
                }
                const tr = document.createElement('tr');
                tr.className = "border-b border-zinc-800/60";
                tr.innerHTML = `
                    <td class="p-2 font-bold text-zinc-200 driver-item-desc">${desc}</td>
                    <td class="p-2"><input type="number" step="any" value="${rohaVal}" class="drv-roha w-full bg-darkbg border border-zinc-700 rounded p-1.5 text-xs text-center text-zinc-200" oninput="calculateDriverNet()"></td>
                    <td class="p-2"><input type="number" step="any" value="${rajahVal}" class="drv-rajah w-full bg-darkbg border border-zinc-700 rounded p-1.5 text-xs text-center text-zinc-200" oninput="calculateDriverNet()"></td>
                    <td class="p-2"><input type="text" value="${noteVal}" placeholder="ملاحظات..." class="drv-note w-full bg-darkbg border border-zinc-700 rounded p-1.5 text-xs text-zinc-200"></td>
                `;
                container.appendChild(tr);
            });
            calculateDriverNet();
        }

        function calculateDriverNet() {
            let totalRoha = 0;
            let totalRajah = 0;
            const rows = document.querySelectorAll('#driverItemsRowsContainer tr');
            rows.forEach(tr => {
                const roha = parseFloat(tr.querySelector('.drv-roha').value) || 0;
                const rajah = parseFloat(tr.querySelector('.drv-rajah').value) || 0;
                totalRoha += roha;
                totalRajah += rajah;
            });

            const formTotalRohaEl = document.getElementById('formTotalRoha');
            const formTotalRajahEl = document.getElementById('formTotalRajah');
            if(formTotalRohaEl) formTotalRohaEl.innerText = totalRoha;
            if(formTotalRajahEl) formTotalRajahEl.innerText = totalRajah;

            const tripDue = parseFloat(document.getElementById('drvTripDue').value) || 0;
            const remaining = parseFloat(document.getElementById('drvRemaining').value) || 0;
            let net = tripDue - remaining;
            document.getElementById('drvNetDue').value = `${net} AED`;
        }

        function handleSaveDriverAccount(e) {
            e.preventDefault();
            if (!canModifyFinancialsOrAccounts()) { alert('عذراً، التعديل في الحسابات مسموح فقط لمحمود، المدير العام، أو المحاسب!'); return; }
            const editId = document.getElementById('driverEditId').value;
            const nowStr = getFormattedDateTime();
            const author = getCurrentUserName();
            
            let items = [];
            let totalDriverExpenses = 0;
            const rows = document.querySelectorAll('#driverItemsRowsContainer tr');
            rows.forEach(tr => {
                const roha = parseFloat(tr.querySelector('.drv-roha').value) || 0;
                const rajah = parseFloat(tr.querySelector('.drv-rajah').value) || 0;
                totalDriverExpenses += (roha + rajah);
                items.push({
                    desc: tr.querySelector('.driver-item-desc').innerText,
                    roha: roha,
                    rajah: rajah,
                    note: tr.querySelector('.drv-note').value || '-'
                });
            });

            const tripDue = parseFloat(document.getElementById('drvTripDue').value) || 0;
            const remaining = parseFloat(document.getElementById('drvRemaining').value) || 0;
            const driverName = document.getElementById('drvName').value;
            const busNo = document.getElementById('drvBusNo').value;
            const date = document.getElementById('drvDate').value;

            if(editId) {
                const idx = db.drivers.findIndex(d => d.id === editId);
                if(idx !== -1) {
                    let rec = db.drivers[idx];
                    rec.date = date;
                    rec.busNo = busNo;
                    rec.driverName = driverName;
                    rec.items = items;
                    rec.totalExpenses = totalDriverExpenses;
                    rec.tripDue = tripDue;
                    rec.remaining = remaining;
                    rec.netDue = tripDue - remaining;
                    if(!rec.auditLog) rec.auditLog = [{action: 'إنشاء', user: rec.createdBy || author, time: rec.createdAt || nowStr}];
                    rec.auditLog.push({action: 'تعديل حساب السائق', user: author, time: nowStr});
                }
                alert('تم تحديث حساب السائق وترحيل المصروفات للصندوق بنجاح!');
                resetDriverForm();
            } else {
                const record = {
                    id: 'drv_' + Date.now(),
                    date: date,
                    busNo: busNo,
                    driverName: driverName,
                    items: items,
                    totalExpenses: totalDriverExpenses,
                    tripDue: tripDue,
                    remaining: remaining,
                    netDue: tripDue - remaining,
                    branch: currentUser.branch || 'فرع عجمان',
                    createdBy: author,
                    createdAt: nowStr,
                    auditLog: [{action: 'إنشاء حساب السائق', user: author, time: nowStr}]
                };
                db.drivers.unshift(record);
                alert('تم حفظ وتسجيل حساب السائق وترحيل مصروفات الرحلة تلقائياً إلى الصندوق المالي!');
                document.getElementById('driverForm').reset();
                document.getElementById('drvDate').value = new Date().toISOString().split('T')[0];
                buildDriverItemsRows();
            }
            saveDB();
            refreshUI();
        }

        function renderDriversTable() {
            const tbody = document.querySelector('#driversTable tbody');
            if(!tbody) return;
            tbody.innerHTML = '';
            let filteredDrivers = getFilteredData(db.drivers);
            filteredDrivers.sort((a, b) => b.id.localeCompare(a.id));

            filteredDrivers.forEach((d, idx) => {
                const realIdx = db.drivers.findIndex(x => x.id === d.id);
                tbody.insertRow().innerHTML = `
                    <td><strong>#${filteredDrivers.length - idx}</strong></td>
                    <td><strong class="text-gold">${d.date}</strong></td>
                    <td>${d.busNo}</td>
                    <td><strong>${d.driverName}</strong></td>
                    <td class="text-red-400 font-bold">${d.totalExpenses || 0} AED</td>
                    <td class="text-emerald-400 font-bold">${d.netDue} AED</td>
                    <td class="space-x-1 space-x-reverse">
                        <button onclick="previewDriverAccount('${d.id}')" class="bg-red-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-file-pdf"></i> معاينة وطباعة</button>
                        <button onclick="editDriverAccount('${d.id}')" class="bg-amber-600 text-black px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i></button>
                        <button onclick="deleteDriverAccount(${realIdx})" class="bg-red-900 text-white px-2 py-1 rounded text-xs"><i class="fa-solid fa-trash"></i></button>
                    </td>
                `;
            });
        }

        function renderFinancialLog() {
            const tbody = document.querySelector('#expensesLogTable tbody');
            if(!tbody) return;
            tbody.innerHTML = '';

            const filteredDrivers = getFilteredData(db.drivers);
            filteredDrivers.forEach(d => {
                d.items.forEach(it => {
                    let itemTotal = (it.roha || 0) + (it.rajah || 0);
                    if(itemTotal > 0) {
                        tbody.insertRow().innerHTML = `
                            <td><span class="bg-amber-950 text-amber-300 px-2 py-0.5 rounded text-xs font-bold">رحلة سائق (${d.driverName} - ${it.desc})</span></td>
                            <td>${d.date}</td>
                            <td>باص: ${d.busNo} | ملاحظات: ${it.note} (الروحة: ${it.roha}, الرجعة: ${it.rajah})</td>
                            <td class="text-red-400 font-bold">${itemTotal} AED</td>
                                    <td>${d.branch}</td>
                        `;
                    }
                });
            });
        }

        function previewDriverAccount(id) {
            const d = db.drivers.find(x => x.id === id);
            if(!d) return;
            document.getElementById('prDriverBus').innerText = d.busNo;
            document.getElementById('prDriverName').innerText = d.driverName;
            document.getElementById('prDriverDate').innerText = d.date;
            document.getElementById('prDriverTotalExp').innerText = `${d.totalExpenses || 0} AED`;
            document.getElementById('prDriverTripDue').innerText = `${d.tripDue} AED`;
            document.getElementById('prDriverRemaining').innerText = `${d.remaining} AED`;
            document.getElementById('prDriverNetDue').innerText = `${d.netDue} AED`;

            let sumRoha = 0;
            let sumRajah = 0;
            const tbody = document.getElementById('prDriverItemsTableBody');
            tbody.innerHTML = '';
            d.items.forEach(it => {
                sumRoha += (it.roha || 0);
                sumRajah += (it.rajah || 0);
                tbody.insertRow().innerHTML = `
                    <td class="border border-slate-300 p-2 font-bold">${it.desc}</td>
                    <td class="border border-slate-300 p-2 text-center">${it.roha}</td>
                    <td class="border border-slate-300 p-2 text-center">${it.rajah}</td>
                    <td class="border border-slate-300 p-2 text-xs">${it.note}</td>
                `;
            });

            const prTotalRohaEl = document.getElementById('prTotalRoha');
            const prTotalRajahEl = document.getElementById('prTotalRajah');
            if(prTotalRohaEl) prTotalRohaEl.innerText = sumRoha;
            if(prTotalRajahEl) prTotalRajahEl.innerText = sumRajah;

            document.getElementById('driverAccountModal').classList.remove('hidden');
        }

        function editDriverAccount(id) {
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بالتعديل في الحسابات!'); return; }
            const d = db.drivers.find(x => x.id === id);
            if(!d) return;
            document.getElementById('driverEditId').value = d.id;
            document.getElementById('drvBusNo').value = d.busNo;
            document.getElementById('drvName').value = d.driverName;
            document.getElementById('drvDate').value = d.date;
            document.getElementById('drvTripDue').value = d.tripDue;
            document.getElementById('drvRemaining').value = d.remaining;
            buildDriverItemsRows(d.items);
            calculateDriverNet();

            document.getElementById('drvSubmitBtn').innerText = 'حفظ تعديلات حساب السائق';
            document.getElementById('cancelEditDriverBtn').classList.remove('hidden');
            
            document.getElementById('driverEditAuditBox').classList.remove('hidden');
            renderAuditLogIntoBox(d.auditLog, d.createdBy, d.createdAt, 'driverEditAuditList');

            switchTab('drivers');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function resetDriverForm() {
            document.getElementById('driverForm').reset();
            document.getElementById('driverEditId').value = '';
            document.getElementById('drvDate').value = new Date().toISOString().split('T')[0];
            buildDriverItemsRows();
            document.getElementById('drvSubmitBtn').innerText = 'حفظ وتصديق حساب السائق وترحيل المصروفات للصندوق';
            document.getElementById('cancelEditDriverBtn').classList.add('hidden');
            document.getElementById('driverEditAuditBox').classList.add('hidden');
        }

        function deleteDriverAccount(idx) {
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بالحذف!'); return; }
            db.drivers.splice(idx, 1);
            saveDB();
            refreshUI();
        }

        // ================= إدارة الرحلات (مقيدة لمحمود والمدير العام فقط) =================
        function handleSaveTrip(e) {
            e.preventDefault();
            if (!isMahmoudOrGeneralManager()) {
                alert('عذراً، إنشاء أو تعديل الرحلة وتغيير حالتها متاح فقط للمستخدم محمود وللمدير العام!');
                return;
            }
            const editId = document.getElementById('tripEditId').value;
            const tripDate = document.getElementById('tripDate').value;
            const tripRoute = document.getElementById('tripRoute').value;
            const tripBusInfo = document.getElementById('tripBusInfo').value;
            const tripStatus = document.getElementById('tripStatus').value;

            if(editId) {
                const idx = db.trips.findIndex(t => t.id === editId);
                if(idx !== -1) {
                    db.trips[idx].date = tripDate || '-';
                    db.trips[idx].route = tripRoute;
                    db.trips[idx].busInfo = tripBusInfo;
                    db.trips[idx].status = tripStatus;
                    alert('تم تعديل بيانات الرحلة بنجاح!');
                }
            } else {
                const newTrip = {
                    id: 'trip_' + Date.now(),
                    date: tripDate || '-',
                    route: tripRoute,
                    busInfo: tripBusInfo,
                    status: tripStatus || 'مجدولة',
                    branch: currentUser.branch || 'فرع عجمان',
                    createdBy: getCurrentUserName()
                };
                db.trips.unshift(newTrip);
                alert('تم إنشاء الرحلة بنجاح!');
            }
            saveDB();
            resetTripForm();
            refreshUI();
        }

        function editTrip(id) {
            if (!isMahmoudOrGeneralManager()) {
                alert('عذراً، تعديل الرحلة وتغيير حالتها متاح فقط للمستخدم محمود وللمدير العام!');
                return;
            }
            const trip = db.trips.find(t => t.id === id);
            if(!trip) return;
            document.getElementById('tripEditId').value = trip.id;
            document.getElementById('tripDate').value = trip.date !== '-' ? trip.date : '';
            document.getElementById('tripRoute').value = trip.route;
            document.getElementById('tripBusInfo').value = trip.busInfo;
            document.getElementById('tripStatus').value = trip.status || 'مجدولة';

            document.getElementById('tripFormTitle').innerText = 'تعديل بيانات الرحلة';
            document.getElementById('tripSubmitBtn').innerText = 'حفظ تعديلات الرحلة';
            document.getElementById('cancelEditTripBtn').classList.remove('hidden');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function markTripDeparted(id) {
            if (!isMahmoudOrGeneralManager()) {
                alert('عذراً، تغيير حالة الرحلة متاح فقط للمستخدم محمود وللمدير العام!');
                return;
            }
            const idx = db.trips.findIndex(t => t.id === id);
            if(idx !== -1) {
                db.trips[idx].status = 'غادرت الرحلة';
                saveDB();
                refreshUI();
                alert('تم تحديث حالة الرحلة إلى: غادرت الرحلة وتم نقل عرض تذاكرها وفواتيرها إلى قسم الإدارة المالية.');
            }
        }

        function resetTripForm() {
            document.getElementById('tripForm').reset();
            document.getElementById('tripEditId').value = '';
            document.getElementById('tripFormTitle').innerText = 'إنشاء / تعديل رحلة';
            document.getElementById('tripSubmitBtn').innerText = 'إنشاء الرحلة';
            document.getElementById('cancelEditTripBtn').classList.add('hidden');
        }

        function renderTripsTable() {
            const tbody = document.querySelector('#tripsTable tbody');
            if(!tbody) return;
            tbody.innerHTML = '';
            
            let tripsList = [...db.trips];
            tripsList.sort((a, b) => b.id.localeCompare(a.id));
            const allowTripModify = isMahmoudOrGeneralManager();
            const isFinOrAdmin = canModifyFinancialsOrAccounts();

            tripsList.forEach((trip, idx) => {
                const realIdx = db.trips.findIndex(x => x.id === trip.id);
                const linkedTickets = db.passengers.filter(p => p.tripId === trip.id).length;
                let statusBadge = '<span class="bg-amber-950 text-amber-300 px-2 py-1 rounded text-xs font-bold">مجدولة</span>';
                if(trip.status === 'غادرت الرحلة') {
                    statusBadge = '<span class="bg-indigo-900 text-indigo-200 px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-plane-departure ml-1"></i>غادرت الرحلة</span>';
                } else if(trip.status === 'مكتملة') {
                    statusBadge = '<span class="bg-emerald-950 text-emerald-300 px-2 py-1 rounded text-xs font-bold">مكتملة</span>';
                } else if(trip.status === 'ملغاة') {
                    statusBadge = '<span class="bg-red-950 text-red-300 px-2 py-1 rounded text-xs font-bold">ملغاة</span>';
                }

                // الرحلات التي غادرت: تُخفى تذاكرها وفواتيرها من هذا الجدول وتظهر في قسم الإدارة المالية للمدير العام والمحاسب ومحمود فقط
                const isDeparted = trip.status === 'غادرت الرحلة';
                let viewBtnHtml = '';
                if (!isDeparted) {
                    viewBtnHtml = `<button onclick="openTripDetailsModal('${trip.id}', 'ops')" class="bg-sky-600 hover:bg-sky-500 text-white px-2.5 py-1 rounded text-xs font-bold"><i class="fa-solid fa-eye ml-1"></i> عرض الرحلة</button>`;
                } else if (isFinOrAdmin) {
                    viewBtnHtml = `<button onclick="switchTab('financials'); openTripDetailsModal('${trip.id}', 'finance');" class="bg-indigo-700 hover:bg-indigo-600 text-white px-2.5 py-1 rounded text-xs font-bold" title="عرض في الإدارة المالية"><i class="fa-solid fa-calculator ml-1"></i> في الإدارة المالية</button>`;
                } else {
                    viewBtnHtml = `<span class="text-[11px] text-zinc-500 px-2"><i class="fa-solid fa-lock ml-1"></i> مغادرة (الإدارة المالية)</span>`;
                }

                tbody.insertRow().innerHTML = `
                    <td><strong>#${tripsList.length - idx}</strong></td>
                    <td><strong class="text-gold">${trip.date}</strong></td>
                    <td>${trip.route}</td>
                    <td>${trip.busInfo}</td>
                    <td>${statusBadge}</td>
                    <td><span class="bg-indigo-950 text-indigo-300 px-2.5 py-1 rounded-full text-xs font-bold">${linkedTickets} تذاكر</span></td>
                    <td class="space-x-1 space-x-reverse whitespace-nowrap">
                        ${viewBtnHtml}
                        ${allowTripModify && trip.status !== 'غادرت الرحلة' ? `<button onclick="markTripDeparted('${trip.id}')" class="bg-indigo-600 text-white px-2 py-1 rounded text-xs font-bold hover:bg-indigo-500"><i class="fa-solid fa-bus"></i> غادرت الرحلة</button>` : ''}
                        ${allowTripModify ? `<button onclick="editTrip('${trip.id}')" class="bg-amber-600 text-black px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i> تعديل</button>` : ''}
                        <button onclick="openManifestForTrip('${trip.date}')" class="bg-emerald-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-file-lines"></i> مانفيستو</button>
                        ${allowTripModify ? `<button onclick="deleteTrip(${realIdx})" class="bg-red-900 text-white px-2 py-1 rounded text-xs"><i class="fa-solid fa-trash"></i></button>` : ''}
                    </td>
                `;
            });
        }

        function populateTripsDropdown() {
            const passSel = document.getElementById('passTripSelect');
            const cargoSel = document.getElementById('cargoTripSelect');
            
            const currentPassVal = passSel ? passSel.value : '';
            const currentCargoVal = cargoSel ? cargoSel.value : '';

            if(passSel) passSel.innerHTML = '<option value="">-- اختر الرحلة أولاً --</option>';
            if(cargoSel) cargoSel.innerHTML = '<option value="">-- اختر الرحلة المرتبطة (اختياري) --</option>';

            let tripsList = [...db.trips];
            tripsList.sort((a, b) => b.id.localeCompare(a.id));

            const passEditId = document.getElementById('passEditId') ? document.getElementById('passEditId').value : '';
            const cargoEditId = document.getElementById('cargoEditId') ? document.getElementById('cargoEditId').value : '';
            const editingPassItem = passEditId ? db.passengers.find(x => String(x.id) === String(passEditId)) : null;
            const editingCargoItem = cargoEditId ? db.cargo.find(x => String(x.id) === String(cargoEditId)) : null;

            tripsList.forEach(trip => {
                const isDeparted = trip.status === 'غادرت الرحلة';
                const text = isDeparted
                    ? `${trip.date !== '-' ? trip.date : 'بدون تاريخ'} (${trip.route}) - ${trip.busInfo} [غادرت الرحلة - الإضافة عبر الإدارة المالية فقط]`
                    : `${trip.date !== '-' ? trip.date : 'بدون تاريخ'} (${trip.route}) - ${trip.busInfo} [${trip.status || 'مجدولة'}]`;
                
                const allowDepartedInSelect = (financeOverrideDepartedTripId && String(financeOverrideDepartedTripId) === String(trip.id)) ||
                                              (editingPassItem && String(editingPassItem.tripId) === String(trip.id)) ||
                                              (editingCargoItem && String(editingCargoItem.tripId) === String(trip.id));

                if(passSel) {
                    const opt = document.createElement('option');
                    opt.value = trip.id;
                    opt.textContent = text;
                    if (isDeparted && !allowDepartedInSelect) {
                        opt.disabled = true;
                    }
                    passSel.appendChild(opt);
                }

                if(cargoSel) {
                    const opt = document.createElement('option');
                    opt.value = trip.id;
                    opt.textContent = text;
                    if (isDeparted && !allowDepartedInSelect) {
                        opt.disabled = true;
                    }
                    cargoSel.appendChild(opt);
                }
            });

            if(passSel && currentPassVal) passSel.value = currentPassVal;
            if(cargoSel && currentCargoVal) cargoSel.value = currentCargoVal;
        }

        function onTripSelectedForTicket() {
            const tripId = document.getElementById('passTripSelect').value;
            const trip = db.trips.find(t => t.id === tripId);
            if(trip && trip.date && trip.date !== '-') {
                document.getElementById('passDate').value = trip.date;
                updateReportingTimeAutomatically();
            }
        }

        function onTripSelectedForCargo() {
            const tripId = document.getElementById('cargoTripSelect').value;
            const trip = db.trips.find(t => t.id === tripId);
            if(trip && trip.date && trip.date !== '-') {
                document.getElementById('cargoDate').value = trip.date;
            }
        }

        function openManifestForTrip(tripDate) {
            document.getElementById('manifestFilterDate').value = tripDate !== '-' ? tripDate : new Date().toISOString().split('T')[0];
            renderPassengerManifestTable();
            document.getElementById('manifestModal').classList.remove('hidden');
        }

        function deleteTrip(idx) {
            if (!isMahmoudOrGeneralManager()) {
                alert('عذراً، حذف الرحلة متاح فقط للمستخدم محمود وللمدير العام!');
                return;
            }
            db.trips.splice(idx, 1);
            saveDB();
            renderTripsTable();
            populateTripsDropdown();
        }

        function exportToPDF(elementId, filePrefix) {
            const element = document.getElementById(elementId);
            element.classList.add('capturing-hide-executor');
            html2canvas(element, { scale: 2, useCORS: true }).then(canvas => {
                element.classList.remove('capturing-hide-executor');
                const imgData = canvas.toDataURL('image/png');
                const pdf = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
                const pageWidth = 297;
                const pageHeight = 210;
                let imgWidth = pageWidth - 10;
                let imgHeight = (canvas.height * imgWidth) / canvas.width;
                if (imgHeight > pageHeight - 10) {
                    imgHeight = pageHeight - 10;
                    imgWidth = (canvas.width * imgHeight) / canvas.height;
                }
                const xOffset = (pageWidth - imgWidth) / 2;
                pdf.addImage(imgData, 'PNG', xOffset, 5, imgWidth, imgHeight);
                pdf.save(`${filePrefix}${Date.now()}.pdf`);
            }).catch(() => element.classList.remove('capturing-hide-executor'));
        }

        function exportMultiPagePDF(elementId, filePrefix) {
            const element = document.getElementById(elementId);
            element.classList.add('capturing-hide-executor');
            html2canvas(element, { scale: 2, useCORS: true }).then(canvas => {
                element.classList.remove('capturing-hide-executor');
                const imgData = canvas.toDataURL('image/png');
                const pdf = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
                const pageWidth = 297, pageHeight = 210, imgWidth = pageWidth;
                const imgHeight = (canvas.height * imgWidth) / canvas.width;
                let heightLeft = imgHeight, position = 0;
                pdf.addImage(imgData, 'PNG', 0, position, imgWidth, imgHeight);
                heightLeft -= pageHeight;
                while (heightLeft > 0) {
                    position = heightLeft - imgHeight;
                    pdf.addPage();
                    pdf.addImage(imgData, 'PNG', 0, position, imgWidth, imgHeight);
                    heightLeft -= pageHeight;
                }
                pdf.save(`${filePrefix}${Date.now()}.pdf`);
            }).catch(() => element.classList.remove('capturing-hide-executor'));
        }

        function exportSystemBackupPDF() {
            document.getElementById('reportDateBadge').innerText = new Date().toLocaleDateString('ar-EG');
            document.getElementById('reportUserBadge').innerText = currentUser ? currentUser.username : 'النظام';
            
            const filteredPass = getFilteredData(db.passengers);
            const filteredCargo = getFilteredData(db.cargo);
            const filteredDebts = getFilteredData(db.debtInvoices);

            document.getElementById('repTotalTkt').innerText = filteredPass.length;
            document.getElementById('repTotalCargo').innerText = filteredCargo.length;
            document.getElementById('repTotalDebt').innerText = filteredDebts.length;

            const tBody = document.getElementById('repTicketsTbody');
            tBody.innerHTML = '';
            filteredPass.slice(0, 15).forEach(p => {
                tBody.insertRow().innerHTML = `
                    <td class="border border-slate-300 p-1.5 font-bold">#${p.id}</td>
                    <td class="border border-slate-300 p-1.5">${p.name}</td>
                    <td class="border border-slate-300 p-1.5">${p.phone}</td>
                    <td class="border border-slate-300 p-1.5">${p.origin} → ${p.destination}</td>
                    <td class="border border-slate-300 p-1.5 font-bold">${p.fare} AED</td>
                    <td class="border border-slate-300 p-1.5">${p.payMethod}</td>
                `;
            });

            const printArea = document.getElementById('systemReportPrintArea');
            printArea.classList.remove('hidden');

            html2canvas(printArea, { scale: 2, useCORS: true }).then(canvas => {
                const imgData = canvas.toDataURL('image/png');
                const pdf = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
                pdf.addImage(imgData, 'PNG', 0, 5, 297, (canvas.height * 297) / canvas.width);
                pdf.save(`WadiBina_System_Backup_Report_${Date.now()}.pdf`);
                printArea.classList.add('hidden');
            });
        }

        function downloadCapturedImage(areaId, prefix) {
            const el = document.getElementById(areaId);
            el.classList.add('capturing-hide-executor');
            html2canvas(el, { scale: 2, useCORS: true }).then(canvas => {
                el.classList.remove('capturing-hide-executor');
                const link = document.createElement('a');
                link.download = `${prefix}${Date.now()}.jpg`;
                link.href = canvas.toDataURL('image/jpeg', 0.95);
                link.click();
            }).catch(() => el.classList.remove('capturing-hide-executor'));
        }

        function updateReportingTimeAutomatically() {
            const origin = document.getElementById('passOrigin').value;
            const dateInput = document.getElementById('passDate').value;
            const timeField = document.getElementById('passReportingTime');
            if(!timeField) return;

            if (!dateInput) {
                if (origin === 'عجمان') timeField.value = '4:00 عصراً';
                else if (origin === 'بني ياس') timeField.value = '7:30 مساءً';
                else if (origin === 'العين') timeField.value = '10:00 ليلا';
                else if (origin === 'عبري') timeField.value = 'اليوم التالي 1:00 صباحاً';
                else timeField.value = '4:00 عصراً';
                return;
            }

            let tripDate = new Date(dateInput);
            let nextDayDate = new Date(tripDate);
            nextDayDate.setDate(tripDate.getDate() + 1);
            let nextDayStr = nextDayDate.toISOString().split('T')[0];

            if (origin === 'عجمان') timeField.value = '4:00 عصراً';
            else if (origin === 'بني ياس') timeField.value = '7:30 مساءً';
            else if (origin === 'العين') timeField.value = '10:00 ليلا';
            else if (origin === 'عبري') timeField.value = `${nextDayStr} 1:00 صباحاً`;
            else timeField.value = '4:00 عصراً';
        }

        function onPassengerCountChanged() {
            const count = parseInt(document.getElementById('passCount').value) || 1;
            const isEdit = !!document.getElementById('passEditId').value;
            if (!isEdit) {
                document.getElementById('passManualTotal').value = count * 350;
            }
            const baseTicketNo = parseInt(document.getElementById('passTicketNo').value) || db.nextTicketNo || 115;

            // الحفاظ على القيم المدخلة مسبقاً إن وجدت عند تغيير رقم التذكرة أو العدد
            const existingNames = Array.from(document.querySelectorAll('.extra-name')).map(el => el.value);
            const existingPhones = Array.from(document.querySelectorAll('.extra-phone')).map(el => el.value);
            const existingPassports = Array.from(document.querySelectorAll('.extra-passport')).map(el => el.value);

            const container = document.getElementById('extraPassengersContainer');
            const rowsContainer = document.getElementById('extraPassengersRows');
            rowsContainer.innerHTML = '';

            if (count > 1) {
                container.classList.remove('hidden');
                for (let i = 1; i < count; i++) {
                    const extraTktNo = baseTicketNo + i;
                    const div = document.createElement('div');
                    div.className = "grid grid-cols-1 sm:grid-cols-4 gap-2 bg-zinc-900 p-2.5 rounded-xl border border-zinc-800 items-center";
                    div.innerHTML = `
                        <div class="flex items-center gap-1.5">
                            <span class="text-[11px] text-gold font-bold whitespace-nowrap">تذكرة #</span>
                            <input type="text" value="${extraTktNo}" class="extra-ticket-no w-full bg-zinc-950 border border-gold/60 rounded p-1.5 text-xs text-gold font-bold text-center" required>
                        </div>
                        <input type="text" value="${existingNames[i-1] || ''}" placeholder="الراكب الإضافي ${i}" class="extra-name bg-darkbg border border-zinc-700 rounded p-1.5 text-xs text-zinc-200" required>
                        <input type="tel" value="${existingPhones[i-1] || ''}" placeholder="رقم الهاتف (اختياري)" class="extra-phone bg-darkbg border border-zinc-700 rounded p-1.5 text-xs text-zinc-200">
                        <input type="text" value="${existingPassports[i-1] || ''}" placeholder="رقم الجواز" class="extra-passport bg-darkbg border border-zinc-700 rounded p-1.5 text-xs text-zinc-200" required>
                    `;
                    rowsContainer.appendChild(div);
                }
            } else {
                container.classList.add('hidden');
            }
        }

        function addCargoItemRow(desc = '', qty = 1, price = 100) {
            const tbody = document.getElementById('cargoItemsRowsContainer');
            if(!tbody) return;
            const tr = document.createElement('tr');
            tr.className = "border-b border-zinc-800/60";
            tr.innerHTML = `
                <td class="p-2"><input type="text" value="${desc}" placeholder="وصف الصنف..." class="cargo-item-desc w-full bg-darkbg border border-zinc-700 rounded p-1.5 text-xs text-zinc-200" required></td>
                <td class="p-2"><input type="number" step="any" value="${qty}" min="0.0001" oninput="calculateCargoTotal()" class="cargo-item-qty w-full bg-darkbg border border-zinc-700 rounded p-1.5 text-xs text-zinc-200 text-center" required></td>
                <td class="p-2"><input type="number" step="any" value="${price}" min="0" oninput="calculateCargoTotal()" class="cargo-item-price w-full bg-darkbg border border-gold rounded p-1.5 text-xs text-gold font-bold text-left" required></td>
                <td class="p-2 text-center"><button type="button" onclick="this.closest('tr').remove(); calculateCargoTotal();" class="text-red-400 hover:text-red-300 p-1"><i class="fa-solid fa-trash"></i></button></td>
            `;
            tbody.appendChild(tr);
            calculateCargoTotal();
        }

        function calculateCargoTotal() {
            let total = 0;
            const rows = document.querySelectorAll('#cargoItemsRowsContainer tr');
            rows.forEach(tr => {
                const qty = parseFloat(tr.querySelector('.cargo-item-qty').value) || 0;
                const price = parseFloat(tr.querySelector('.cargo-item-price').value) || 0;
                total += (qty * price);
            });
            document.getElementById('cargoCalculatedTotal').innerText = `${total} AED`;
            document.getElementById('cargoManualTotal').value = total;
        }

        function handleSavePassenger(e) {
            e.preventDefault();
            const editId = document.getElementById('passEditId').value;
            const ticketNo = document.getElementById('passTicketNo').value.trim();
            const tripId = document.getElementById('passTripSelect').value;
            if(!tripId) { alert('الرجاء اختيار الرحلة المرتبطة أولاً!'); return; }
            
            const selectedTripForPass = db.trips.find(t => String(t.id) === String(tripId));
            if (!isMahmoud() && selectedTripForPass && selectedTripForPass.status === 'غادرت الرحلة') {
                if (!editId && (!canModifyFinancialsOrAccounts() || String(financeOverrideDepartedTripId) !== String(tripId))) {
                    alert('عذراً، الوسيلة الوحيدة لإضافة تذكرة لرحلة غادرت هي عن طريق الإدارة المالية!');
                    return;
                }
                if (editId && !canModifyFinancialsOrAccounts()) {
                    alert('عذراً، بعد مغادرة الرحلة لا يمكن تعديل بيانات التذكرة إلا من الإدارة المالية!');
                    return;
                }
            }

            const count = parseInt(document.getElementById('passCount').value) || 1;
            const nowStr = getFormattedDateTime();
            const author = getCurrentUserName();
            const baseNum = parseInt(ticketNo) || 0;
            
            let extraList = [];
            let maxIssuedTicketNo = baseNum;
            if (count > 1) {
                const extraTktNos = document.querySelectorAll('.extra-ticket-no');
                const names = document.querySelectorAll('.extra-name');
                const phones = document.querySelectorAll('.extra-phone');
                const passports = document.querySelectorAll('.extra-passport');
                for (let i = 0; i < names.length; i++) {
                    const exTkt = (extraTktNos[i] && extraTktNos[i].value.trim())
                        ? extraTktNos[i].value.trim()
                        : (baseNum ? String(baseNum + i + 1) : `${ticketNo}-${i + 1}`);
                    const exNum = parseInt(exTkt) || 0;
                    if (exNum > maxIssuedTicketNo) maxIssuedTicketNo = exNum;
                    extraList.push({
                        ticketNo: exTkt,
                        name: names[i].value,
                        phone: phones[i].value,
                        passport: passports[i].value
                    });
                }
            }

            const agentVal = document.getElementById('passAgent').value.trim();
            const nameVal = document.getElementById('passName').value;
            const phoneVal = document.getElementById('passPhone').value;
            const passVal = document.getElementById('passPassport').value;
            const originVal = document.getElementById('passOrigin').value;
            const destVal = document.getElementById('passDestination').value;
            const dateVal = document.getElementById('passDate').value || '-';
            const repTimeVal = document.getElementById('passReportingTime').value;
            const notesVal = document.getElementById('passNotes') ? document.getElementById('passNotes').value.trim() : '';
            const fareVal = parseFloat(document.getElementById('passManualTotal').value) || (count * 350);
            const payVal = document.getElementById('passPayMethod').value;

            if (editId) {
                const idx = db.passengers.findIndex(p => String(p.id) === String(editId));
                if (idx !== -1) {
                    let item = db.passengers[idx];
                    const oldTicketId = String(item.id);
                    const idChanged = ticketNo && ticketNo !== oldTicketId;
                    if (idChanged) {
                        item.id = ticketNo;
                    }
                    item.tripId = tripId;
                    item.agent = agentVal;
                    item.name = nameVal;
                    item.phone = phoneVal;
                    item.passport = passVal;
                    item.passengerCount = count;
                    item.extraPassengers = extraList;
                    item.origin = originVal;
                    item.destination = destVal;
                    item.date = dateVal;
                    item.reportingTime = repTimeVal;
                    item.notes = notesVal;
                    item.fare = fareVal;
                    item.payMethod = payVal;

                    if(!item.auditLog) item.auditLog = [{action: 'إنشاء التذكرة', user: item.createdBy || author, time: item.createdAt || nowStr}];
                    item.auditLog.push({
                        action: idChanged ? `تعديل بيانات التذكرة وتغيير رقمها من #${oldTicketId} إلى #${ticketNo}` : 'تعديل بيانات التذكرة',
                        user: author,
                        time: nowStr
                    });
                }
                saveDB(true);
                alert(ticketNo !== String(editId) ? `تم قبول التعديل وتغيير رقم التذكرة إلى #${ticketNo} وحفظه فوراً!` : 'تم تحديث التذكرة وحفظها فوراً بنجاح!');
                resetPassengerForm();
            } else {
                const tktData = {
                    id: ticketNo,
                    tripId: tripId,
                    agent: agentVal,
                    name: nameVal,
                    phone: phoneVal,
                    passport: passVal,
                    passengerCount: count,
                    extraPassengers: extraList,
                    origin: originVal,
                    destination: destVal,
                    date: dateVal,
                    reportingTime: repTimeVal,
                    notes: notesVal,
                    fare: fareVal,
                    payMethod: payVal,
                    branch: currentUser.branch || 'فرع عجمان',
                    createdBy: author,
                    createdAt: nowStr,
                    auditLog: [{action: 'إنشاء التذكرة', user: author, time: nowStr}]
                };
                db.passengers.unshift(tktData);
                db.nextTicketNo = (maxIssuedTicketNo || parseInt(ticketNo)) + 1;
                financeOverrideDepartedTripId = null;
                document.getElementById('passengerForm').reset();
                document.getElementById('passDate').value = new Date().toISOString().split('T')[0];
                onPassengerCountChanged();
                updateReportingTimeAutomatically();
                const extraTktMsg = extraList.length > 0 ? ` وتذاكر الركاب الإضافيين (${extraList.map(e => '#' + e.ticketNo).join('، ')})` : '';
                alert(`تم إصدار التذكرة بنجاح برقم #${ticketNo}${extraTktMsg}`);
            }
            validateAndRepairDB();
            saveDB(true);
            refreshUI();
        }

        function editPassenger(id) {
            const item = db.passengers.find(x => String(x.id) === String(id));
            if(!item) return;
            if (item.tripId) {
                const trip = db.trips.find(t => String(t.id) === String(item.tripId));
                if (!isMahmoud() && trip && trip.status === 'غادرت الرحلة' && !canModifyFinancialsOrAccounts()) {
                    alert('عذراً، بعد مغادرة الرحلة لا يمكن تعديل التذكرة إلا من الإدارة المالية!');
                    return;
                }
            }
            document.getElementById('passEditId').value = item.id;
            populateTripsDropdown();
            document.getElementById('passTicketNo').value = item.id;
            document.getElementById('passTripSelect').value = item.tripId || '';
            document.getElementById('passAgent').value = item.agent || '';
            document.getElementById('passCount').value = item.passengerCount || 1;
            onPassengerCountChanged();
            document.getElementById('passDate').value = item.date !== '-' ? item.date : '';
            document.getElementById('passManualTotal').value = item.fare || 350;
            document.getElementById('passName').value = item.name || '';
            document.getElementById('passPhone').value = item.phone || '';
            document.getElementById('passPassport').value = item.passport || '';
            document.getElementById('passOrigin').value = item.origin || 'عجمان';
            document.getElementById('passDestination').value = item.destination || 'عدن';
            document.getElementById('passPayMethod').value = item.payMethod || 'مدفوع';
            document.getElementById('passReportingTime').value = item.reportingTime || '';
            if (document.getElementById('passNotes')) document.getElementById('passNotes').value = item.notes || '';

            if (item.extraPassengers && item.extraPassengers.length > 0) {
                const extraTktNos = document.querySelectorAll('.extra-ticket-no');
                const names = document.querySelectorAll('.extra-name');
                const phones = document.querySelectorAll('.extra-phone');
                const passports = document.querySelectorAll('.extra-passport');
                item.extraPassengers.forEach((ex, i) => {
                    if (extraTktNos[i] && ex.ticketNo) extraTktNos[i].value = ex.ticketNo;
                    if (names[i]) names[i].value = ex.name || '';
                    if (phones[i]) phones[i].value = ex.phone || '';
                    if (passports[i]) passports[i].value = ex.passport || '';
                });
            }
            document.getElementById('passFormTitle').innerText = `تعديل التذكرة #${item.id}`;
            document.getElementById('passSubmitBtn').innerText = 'حفظ التعديلات';
            document.getElementById('cancelEditPassBtn').classList.remove('hidden');

            document.getElementById('passEditAuditBox').classList.remove('hidden');
            renderAuditLogIntoBox(item.auditLog, item.createdBy, item.createdAt, 'passEditAuditList');

            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function resetPassengerForm() {
            document.getElementById('passengerForm').reset();
            document.getElementById('passEditId').value = '';
            financeOverrideDepartedTripId = null;
            populateTripsDropdown();
            calculateNextSequenceNumbers();
            document.getElementById('passDate').value = new Date().toISOString().split('T')[0];
            document.getElementById('passFormTitle').innerText = 'إصدار تذكرة سفر جديدة';
            document.getElementById('passSubmitBtn').innerText = 'حفظ وإصدار التذكرة';
            document.getElementById('cancelEditPassBtn').classList.add('hidden');
            document.getElementById('passEditAuditBox').classList.add('hidden');
            onPassengerCountChanged();
            updateReportingTimeAutomatically();
        }

        function handleSaveCargo(e) {
            e.preventDefault();
            const editId = document.getElementById('cargoEditId').value;
            const invNo = document.getElementById('cargoInvNo').value.trim();
            const tripId = document.getElementById('cargoTripSelect').value || '';
            
            if (!isMahmoud() && tripId) {
                const selectedTripForCargo = db.trips.find(t => String(t.id) === String(tripId));
                if (selectedTripForCargo && selectedTripForCargo.status === 'غادرت الرحلة') {
                    if (!editId && (!canModifyFinancialsOrAccounts() || String(financeOverrideDepartedTripId) !== String(tripId))) {
                        alert('عذراً، الوسيلة الوحيدة لإضافة فاتورة شحن لرحلة غادرت هي عن طريق الإدارة المالية!');
                        return;
                    }
                    if (editId && !canModifyFinancialsOrAccounts()) {
                        alert('عذراً، بعد مغادرة الرحلة لا يمكن تعديل الفاتورة إلا من الإدارة المالية!');
                        return;
                    }
                }
            }

            const nowStr = getFormattedDateTime();
            const author = getCurrentUserName();

            let itemsList = [];
            const rows = document.querySelectorAll('#cargoItemsRowsContainer tr');
            rows.forEach(tr => {
                itemsList.push({
                    desc: tr.querySelector('.cargo-item-desc').value,
                    qty: parseFloat(tr.querySelector('.cargo-item-qty').value) || 1,
                    price: parseFloat(tr.querySelector('.cargo-item-price').value) || 0
                });
            });

            const dateVal = document.getElementById('cargoDate').value || '-';
            const sName = document.getElementById('cargoSenderName').value;
            const sPhone = document.getElementById('cargoSenderPhone').value;
            const sAddr = document.getElementById('cargoSenderAddress').value || 'عجمان';
            const rName = document.getElementById('cargoReceiverName').value;
            const rPhone = document.getElementById('cargoReceiverPhone').value;
            const rAddr = document.getElementById('cargoReceiverAddress').value || 'عدن';
            const gTotal = parseFloat(document.getElementById('cargoManualTotal').value) || 0;
            const pStatus = document.getElementById('cargoPaymentStatus').value;
            const cNotes = document.getElementById('cargoNotes') ? document.getElementById('cargoNotes').value.trim() : '';

            if (editId) {
                const idx = db.cargo.findIndex(c => String(c.id) === String(editId));
                if (idx !== -1) {
                    let item = db.cargo[idx];
                    const oldCargoId = String(item.id);
                    const idChanged = invNo && invNo !== oldCargoId;
                    if (idChanged) {
                        item.id = invNo;
                    }
                    item.tripId = tripId;
                    item.date = dateVal;
                    item.sender = sName;
                    item.senderPhone = sPhone;
                    item.senderAddress = sAddr;
                    item.receiver = rName;
                    item.receiverPhone = rPhone;
                    item.receiverAddress = rAddr;
                    item.items = itemsList;
                    item.grandTotal = gTotal;
                    item.paymentStatus = pStatus;
                    item.notes = cNotes;

                    if(!item.auditLog) item.auditLog = [{action: 'إنشاء الفاتورة', user: item.createdBy || author, time: item.createdAt || nowStr}];
                    item.auditLog.push({
                        action: idChanged ? `تعديل فاتورة الشحن وتغيير رقمها من #${oldCargoId} إلى #${invNo}` : 'تعديل فاتورة الشحن',
                        user: author,
                        time: nowStr
                    });
                }
                saveDB(true);
                alert(invNo !== String(editId) ? `تم قبول التعديل وتغيير رقم الفاتورة إلى #${invNo} وحفظه فوراً!` : 'تم تحديث فاتورة الشحن وحفظها فوراً بنجاح!');
                resetCargoForm();
            } else {
                const cargoData = {
                    id: invNo,
                    tripId: tripId,
                    date: dateVal,
                    sender: sName,
                    senderPhone: sPhone,
                    senderAddress: sAddr,
                    receiver: rName,
                    receiverPhone: rPhone,
                    receiverAddress: rAddr,
                    items: itemsList,
                    grandTotal: gTotal,
                    paymentStatus: pStatus,
                    notes: cNotes,
                    branch: currentUser.branch || 'فرع عجمان',
                    createdBy: author,
                    createdAt: nowStr,
                    auditLog: [{action: 'إنشاء الفاتورة', user: author, time: nowStr}]
                };
                db.cargo.unshift(cargoData);
                financeOverrideDepartedTripId = null;
                document.getElementById('cargoForm').reset();
                document.getElementById('cargoItemsRowsContainer').innerHTML = '';
                addCargoItemRow();
                calculateNextSequenceNumbers();
                alert('تم حفظ فاتورة الشحن بنجاح!');
            }
            validateAndRepairDB();
            saveDB(true);
            refreshUI();
        }

        function editCargo(id) {
            const item = db.cargo.find(x => String(x.id) === String(id));
            if(!item) return;
            if (item.tripId) {
                const trip = db.trips.find(t => String(t.id) === String(item.tripId));
                if (!isMahmoud() && trip && trip.status === 'غادرت الرحلة' && !canModifyFinancialsOrAccounts()) {
                    alert('عذراً، بعد مغادرة الرحلة لا يمكن تعديل الفاتورة إلا من الإدارة المالية!');
                    return;
                }
            }
            document.getElementById('cargoEditId').value = item.id;
            populateTripsDropdown();
            document.getElementById('cargoInvNo').value = item.id;
            document.getElementById('cargoTripSelect').value = item.tripId || '';
            document.getElementById('cargoDate').value = item.date !== '-' ? item.date : '';
            document.getElementById('cargoPaymentStatus').value = item.paymentStatus || 'مدفوع';
            document.getElementById('cargoSenderName').value = item.sender || '';
            document.getElementById('cargoSenderPhone').value = item.senderPhone || '';
            document.getElementById('cargoSenderAddress').value = item.senderAddress || 'عجمان';
            document.getElementById('cargoReceiverName').value = item.receiver || '';
            document.getElementById('cargoReceiverPhone').value = item.receiverPhone || '';
            document.getElementById('cargoReceiverAddress').value = item.receiverAddress || 'عدن';
            if (document.getElementById('cargoNotes')) document.getElementById('cargoNotes').value = item.notes || '';

            const tbody = document.getElementById('cargoItemsRowsContainer');
            tbody.innerHTML = '';
            if (item.items && item.items.length > 0) {
                item.items.forEach(it => { addCargoItemRow(it.desc, it.qty, it.price); });
            } else {
                addCargoItemRow('أمتعة متنوعة', 1, item.grandTotal || 100);
            }

            document.getElementById('cargoFormTitle').innerText = `تعديل فاتورة الشحن #${item.id}`;
            document.getElementById('cargoSubmitBtn').innerText = 'حفظ التعديلات';
            document.getElementById('cancelEditCargoBtn').classList.remove('hidden');

            document.getElementById('cargoEditAuditBox').classList.remove('hidden');
            renderAuditLogIntoBox(item.auditLog, item.createdBy, item.createdAt, 'cargoEditAuditList');

            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function resetCargoForm() {
            document.getElementById('cargoForm').reset();
            document.getElementById('cargoEditId').value = '';
            financeOverrideDepartedTripId = null;
            populateTripsDropdown();
            calculateNextSequenceNumbers();
            document.getElementById('cargoTripSelect').value = '';
            document.getElementById('cargoItemsRowsContainer').innerHTML = '';
            addCargoItemRow();
            document.getElementById('cargoFormTitle').innerText = 'فاتورة أمتعة وبضائع (بأرقام كسرية دقيقة للأسعار)';
            document.getElementById('cargoSubmitBtn').innerText = 'حفظ فاتورة الشحن والأصناف';
            document.getElementById('cancelEditCargoBtn').classList.add('hidden');
            document.getElementById('cargoEditAuditBox').classList.add('hidden');
        }

        function handleGlobalSearch() {
            const q = document.getElementById('globalSearchInput').value.toLowerCase().trim();
            const typeFilter = document.getElementById('globalSearchType').value;
            const payFilter = document.getElementById('advFilterPayment').value;
            const originFilter = document.getElementById('advFilterOrigin').value;
            const destFilter = document.getElementById('advFilterDestination').value;

            let passList = getFilteredData(db.passengers);
            let cargoList = getFilteredData(db.cargo);

            // إخفاء تذاكر وفواتير الرحلات التي غادرت من العرض العام (تظهر فقط في الإدارة المالية في عرض الرحلة للمدير العام والمحاسب ومحمود)
            passList = passList.filter(p => {
                if (!p.tripId) return true;
                const trip = (db.trips || []).find(t => String(t.id) === String(p.tripId));
                return !(trip && trip.status === 'غادرت الرحلة');
            });

            cargoList = cargoList.filter(c => {
                if (!c.tripId) return true;
                const trip = (db.trips || []).find(t => String(t.id) === String(c.tripId));
                return !(trip && trip.status === 'غادرت الرحلة');
            });

            passList = passList.filter(p => {
                const matchText = !q || String(p.id).toLowerCase().includes(q) || (p.name && p.name.toLowerCase().includes(q)) || (p.phone && p.phone.includes(q)) || (p.extraPassengers && p.extraPassengers.some(ex => (ex.name && ex.name.toLowerCase().includes(q)) || (ex.ticketNo && String(ex.ticketNo).toLowerCase().includes(q))));
                const matchPay = payFilter === 'all' || p.payMethod === payFilter;
                const matchOrigin = originFilter === 'all' || p.origin === originFilter;
                const matchDest = destFilter === 'all' || p.destination === destFilter;
                return matchText && matchPay && matchOrigin && matchDest;
            });

            cargoList = cargoList.filter(c => {
                const matchText = !q || String(c.id).toLowerCase().includes(q) || (c.sender && c.sender.toLowerCase().includes(q)) || (c.receiver && c.receiver.toLowerCase().includes(q)) || (c.items && c.items.some(it => it.desc.toLowerCase().includes(q)));
                const matchPay = payFilter === 'all' || c.paymentStatus === payFilter;
                const matchOrigin = originFilter === 'all' || (c.senderAddress && c.senderAddress.includes(originFilter));
                const matchDest = destFilter === 'all' || (c.receiverAddress && c.receiverAddress.includes(destFilter));
                return matchText && matchPay && matchOrigin && matchDest;
            });

            renderPassengersTable(typeFilter === 'cargo' ? [] : passList);
            renderCargoTable(typeFilter === 'ticket' ? [] : cargoList);
        }

        function resetGlobalSearch() {
            document.getElementById('globalSearchInput').value = '';
            document.getElementById('globalSearchType').value = 'all';
            document.getElementById('advFilterPayment').value = 'all';
            document.getElementById('advFilterOrigin').value = 'all';
            document.getElementById('advFilterDestination').value = 'all';
            handleGlobalSearch();
        }

        function updatePassengerPaymentStatus(id, newStatus) {
            const idx = db.passengers.findIndex(x => String(x.id) === String(id));
            if (idx !== -1) {
                const nowStr = getFormattedDateTime();
                const author = getCurrentUserName();
                let item = db.passengers[idx];
                if (item.tripId) {
                    const trip = db.trips.find(t => String(t.id) === String(item.tripId));
                    if (!isMahmoud() && trip && trip.status === 'غادرت الرحلة' && !canModifyFinancialsOrAccounts()) {
                        alert('عذراً، بعد مغادرة الرحلة لا يمكن تعديل السداد إلا من الإدارة المالية!');
                        refreshUI();
                        return;
                    }
                }
                item.payMethod = newStatus;
                if(!item.auditLog) item.auditLog = [{action: 'إنشاء', user: item.createdBy || author, time: item.createdAt || nowStr}];
                item.auditLog.push({action: `تغيير حالة السداد إلى (${newStatus})`, user: author, time: nowStr});
                saveDB();
                refreshUI();
            }
        }

        function renderPassengersTable(list = getFilteredData(db.passengers)) {
            const tbody = document.querySelector('#passengersTable tbody');
            if(!tbody) return;
            tbody.innerHTML = '';

            let sortedList = [...list].sort((a, b) => (parseInt(b.id) || 0) - (parseInt(a.id) || 0));

            let totalRev = 0;
            sortedList.forEach((p) => {
                const realIdx = db.passengers.findIndex(x => String(x.id) === String(p.id));
                totalRev += (p.fare || 0);
                const extraNames = (p.extraPassengers && p.extraPassengers.length > 0)
                    ? p.extraPassengers.map(ex => `<span class="text-amber-300 font-bold">#${ex.ticketNo || '-'}</span> ${ex.name}`).join('، ')
                    : '-';
                const trip = (db.trips || []).find(t => String(t.id) === String(p.tripId));
                const isDeparted = trip && trip.status === 'غادرت الرحلة';
                const canEditThis = !isDeparted || canModifyFinancialsOrAccounts();

                tbody.insertRow().innerHTML = `
                    <td><strong>#${p.id}</strong></td>
                    <td>${p.agent || '-'}</td>
                    <td><strong>${p.name}</strong></td>
                    <td><span class="text-[11px] text-zinc-300">${extraNames}</span></td>
                    <td>${p.phone}</td>
                    <td>${p.origin} → ${p.destination}</td>
                    <td><strong class="text-gold">${p.date || '-'}</strong></td>
                    <td><strong>${p.fare} AED</strong></td>
                    <td><span class="text-[11px] text-amber-300">${p.notes || '-'}</span></td>
                    <td>
                        <select ${!canEditThis ? 'disabled' : ''} onchange="updatePassengerPaymentStatus('${p.id}', this.value)" class="bg-zinc-900 border ${p.payMethod === 'مدفوع' ? 'border-emerald-500 text-emerald-400' : 'border-amber-500 text-amber-300'} rounded-lg px-2 py-1 text-xs font-bold outline-none ${!canEditThis ? 'opacity-60 cursor-not-allowed' : ''}">
                            <option value="مدفوع" ${p.payMethod === 'مدفوع' ? 'selected' : ''}>مدفوع</option>
                            <option value="الدفع عند الباص" ${p.payMethod === 'الدفع عند الباص' ? 'selected' : ''}>الدفع عند الباص</option>
                            <option value="مؤجل باليمن" ${p.payMethod === 'مؤجل باليمن' ? 'selected' : ''}>مؤجل باليمن</option>
                        </select>
                    </td>
                    <td><span class="bg-zinc-800 text-zinc-300 px-2 py-0.5 rounded text-xs">${p.branch || 'فرع عجمان'}</span></td>
                    <td class="space-x-1 space-x-reverse">
                        <button onclick="previewTicketImage('${p.id}')" class="bg-amber-600 text-black px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-image"></i> بوليصة</button>
                        ${canEditThis ? `<button onclick="editPassenger('${p.id}')" class="bg-sky-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i></button>` : ''}
                        ${canEditThis ? `<button onclick="deletePassenger(${realIdx})" class="bg-red-900 text-white px-2 py-1 rounded text-xs"><i class="fa-solid fa-trash"></i></button>` : ''}
                    </td>
                `;
            });
            document.getElementById('statTicketCount').innerText = sortedList.length;
            document.getElementById('statTicketRevenue').innerText = `${totalRev} AED`;
        }

        function updateCargoPaymentStatus(id, newStatus) {
            const idx = db.cargo.findIndex(x => String(x.id) === String(id));
            if (idx !== -1) {
                const nowStr = getFormattedDateTime();
                const author = getCurrentUserName();
                let item = db.cargo[idx];
                if (item.tripId) {
                    const trip = db.trips.find(t => String(t.id) === String(item.tripId));
                    if (!isMahmoud() && trip && trip.status === 'غادرت الرحلة' && !canModifyFinancialsOrAccounts()) {
                        alert('عذراً، بعد مغادرة الرحلة لا يمكن تعديل السداد إلا من الإدارة المالية!');
                        refreshUI();
                        return;
                    }
                }
                item.paymentStatus = newStatus;
                if(!item.auditLog) item.auditLog = [{action: 'إنشاء', user: item.createdBy || author, time: item.createdAt || nowStr}];
                item.auditLog.push({action: `تغيير حالة السداد إلى (${newStatus})`, user: author, time: nowStr});
                saveDB();
                refreshUI();
            }
        }

        function renderCargoTable(list = getFilteredData(db.cargo)) {
            const tbody = document.querySelector('#cargoTable tbody');
            if(!tbody) return;
            tbody.innerHTML = '';

            let sortedList = [...list].sort((a, b) => (parseInt(b.id) || 0) - (parseInt(a.id) || 0));

            sortedList.forEach((c) => {
                const realIdx = db.cargo.findIndex(x => String(x.id) === String(c.id));
                const itemsCount = c.items ? c.items.length : 1;
                const trip = (db.trips || []).find(t => String(t.id) === String(c.tripId));
                const tripInfoText = trip ? `${trip.date !== '-' ? trip.date : ''} (${trip.route})` : '-';
                const isDeparted = trip && trip.status === 'غادرت الرحلة';
                const canEditThis = !isDeparted || canModifyFinancialsOrAccounts();

                tbody.insertRow().innerHTML = `
                    <td><strong>#${c.id}</strong></td>
                    <td><strong class="text-gold">${c.date || '-'}</strong></td>
                    <td><strong>${c.sender}</strong></td>
                    <td><strong>${c.receiver}</strong> <span class="text-zinc-400 text-[11px]">(${c.receiverAddress || 'عدن'})</span></td>
                    <td><span class="text-[11px] text-indigo-300 font-bold">${tripInfoText}</span></td>
                    <td><span class="bg-zinc-800 px-2 py-0.5 rounded text-xs font-bold text-gold">${itemsCount} أصناف</span></td>
                    <td><strong>${c.grandTotal} AED</strong></td>
                    <td><span class="text-[11px] text-amber-300">${c.notes || '-'}</span></td>
                    <td>
                        <select ${!canEditThis ? 'disabled' : ''} onchange="updateCargoPaymentStatus('${c.id}', this.value)" class="bg-zinc-900 border ${c.paymentStatus === 'مدفوع' ? 'border-emerald-500 text-emerald-400' : 'border-amber-500 text-amber-300'} rounded-lg px-2 py-1 text-xs font-bold outline-none ${!canEditThis ? 'opacity-60 cursor-not-allowed' : ''}">
                            <option value="مدفوع" ${c.paymentStatus === 'مدفوع' ? 'selected' : ''}>مدفوع</option>
                            <option value="أجل بالامارات" ${c.paymentStatus === 'أجل بالامارات' ? 'selected' : ''}>أجل بالامارات</option>
                            <option value="الدفع باليمن" ${c.paymentStatus === 'الدفع باليمن' ? 'selected' : ''}>الدفع باليمن</option>
                            <option value="مؤجل باليمن" ${c.paymentStatus === 'مؤجل باليمن' ? 'selected' : ''}>مؤجل باليمن</option>
                        </select>
                    </td>
                    <td><span class="bg-zinc-800 text-zinc-300 px-2 py-0.5 rounded text-xs">${c.branch || 'فرع عجمان'}</span></td>
                    <td class="space-x-1 space-x-reverse">
                        <button onclick="previewCargoImage('${c.id}')" class="bg-indigo-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-file-invoice"></i> فاتورة</button>
                        ${canEditThis ? `<button onclick="editCargo('${c.id}')" class="bg-sky-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i></button>` : ''}
                        ${canEditThis ? `<button onclick="deleteCargo(${realIdx})" class="bg-red-900 text-white px-2 py-1 rounded text-xs"><i class="fa-solid fa-trash"></i></button>` : ''}
                    </td>
                `;
            });
        }

        // ================= تأشيرات العبور =================
        function onTransitIdentityChange() {
            const identity = document.getElementById('transitIdentity').value;
            const amountInput = document.getElementById('transitAmount');
            const label = document.getElementById('transitAmountLabel');
            if (identity === 'زيارة') {
                amountInput.min = 150;
                amountInput.max = 200;
                if (!document.getElementById('transitEditId').value) amountInput.value = 150;
                label.innerText = 'المبلغ (درهم - النطاق المسموح: 150 إلى 200) *';
            } else {
                amountInput.min = 80;
                amountInput.max = 100;
                if (!document.getElementById('transitEditId').value) amountInput.value = 80;
                label.innerText = 'المبلغ (درهم - النطاق المسموح: 80 إلى 100) *';
            }
        }

        function handleSaveTransit(e) {
            e.preventDefault();
            if (!db.transitVisas) db.transitVisas = [];
            const editId = document.getElementById('transitEditId').value;
            const invNo = document.getElementById('transitInvNo').value.trim();
            const agent = document.getElementById('transitAgent').value.trim();
            const name = document.getElementById('transitName').value.trim();
            const passport = document.getElementById('transitPassport').value.trim();
            const identity = document.getElementById('transitIdentity').value;
            const requestNo = document.getElementById('transitRequestNo').value.trim();
            const amount = parseFloat(document.getElementById('transitAmount').value) || 0;

            if (!isMahmoud()) {
                if (identity === 'زيارة' && (amount < 150 || amount > 200)) {
                    alert('عذراً، مبلغ الزيارة يجب أن يكون بين 150 و 200 درهم!');
                    return;
                }
                if (identity === 'مقيم' && (amount < 80 || amount > 100)) {
                    alert('عذراً، مبلغ المقيم يجب أن يكون بين 80 و 100 درهم!');
                    return;
                }
            }

            const nowStr = getFormattedDateTime();
            const author = getCurrentUserName();

            if (editId) {
                const idx = db.transitVisas.findIndex(x => String(x.id) === String(editId));
                if (idx !== -1) {
                    let item = db.transitVisas[idx];
                    item.id = invNo;
                    item.agent = agent;
                    item.name = name;
                    item.passport = passport;
                    item.identity = identity;
                    item.requestNo = requestNo;
                    item.amount = amount;
                    if (!item.auditLog) item.auditLog = [{action: 'إنشاء فاتورة تأشيرة', user: item.createdBy || author, time: item.createdAt || nowStr}];
                    item.auditLog.push({action: 'تعديل فاتورة تأشيرة عبور', user: author, time: nowStr});
                }
                alert('تم تعديل فاتورة تأشيرة العبور بنجاح!');
                resetTransitForm();
            } else {
                const newItem = {
                    id: invNo,
                    agent: agent,
                    name: name,
                    passport: passport,
                    identity: identity,
                    requestNo: requestNo,
                    amount: amount,
                    paymentStatus: 'غير مدفوع',
                    branch: currentUser ? (currentUser.branch || 'فرع عجمان') : 'فرع عجمان',
                    createdBy: author,
                    createdAt: nowStr,
                    auditLog: [{action: 'إنشاء فاتورة تأشيرة عبور', user: author, time: nowStr}]
                };
                db.transitVisas.unshift(newItem);
                alert(`تم تسجيل فاتورة تأشيرة العبور برقم #${invNo} بنجاح! يمكنك الآن اختيار حالة السداد من الجدول.`);
                resetTransitForm();
            }

            validateAndRepairDB();
            saveDB(true);
            refreshUI();
        }

        function updateTransitPaymentStatus(id, newStatus) {
            const idx = (db.transitVisas || []).findIndex(x => String(x.id) === String(id));
            if (idx !== -1) {
                const nowStr = getFormattedDateTime();
                const author = getCurrentUserName();
                let item = db.transitVisas[idx];
                item.paymentStatus = newStatus;
                if (!item.auditLog) item.auditLog = [];
                item.auditLog.push({action: `تغيير حالة السداد إلى (${newStatus})`, user: author, time: nowStr});
                saveDB();
                refreshUI();
            }
        }

        function editTransitVisa(id) {
            const item = (db.transitVisas || []).find(x => String(x.id) === String(id));
            if (!item) return;
            document.getElementById('transitEditId').value = item.id;
            document.getElementById('transitInvNo').value = item.id;
            document.getElementById('transitAgent').value = item.agent || '';
            document.getElementById('transitName').value = item.name || '';
            document.getElementById('transitPassport').value = item.passport || '';
            document.getElementById('transitIdentity').value = item.identity || 'زيارة';
            onTransitIdentityChange();
            document.getElementById('transitRequestNo').value = item.requestNo || '';
            document.getElementById('transitAmount').value = item.amount || 150;

            document.getElementById('transitFormTitle').innerText = `تعديل فاتورة تأشيرة عبور #${item.id}`;
            document.getElementById('transitSubmitBtn').innerText = 'حفظ التعديلات';
            document.getElementById('cancelEditTransitBtn').classList.remove('hidden');

            document.getElementById('transitEditAuditBox').classList.remove('hidden');
            renderAuditLogIntoBox(item.auditLog, item.createdBy, item.createdAt, 'transitEditAuditList');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function resetTransitForm() {
            document.getElementById('transitForm').reset();
            document.getElementById('transitEditId').value = '';
            document.getElementById('transitAgent').value = 'مباشر';
            document.getElementById('transitIdentity').value = 'زيارة';
            onTransitIdentityChange();
            calculateNextSequenceNumbers();
            document.getElementById('transitFormTitle').innerText = 'إنشاء فاتورة تأشيرة عبور جديدة';
            document.getElementById('transitSubmitBtn').innerText = 'حفظ وإنشاء فاتورة تأشيرة العبور';
            document.getElementById('cancelEditTransitBtn').classList.add('hidden');
            document.getElementById('transitEditAuditBox').classList.add('hidden');
        }

        function deleteTransitVisa(idx) {
            db.transitVisas.splice(idx, 1);
            saveDB();
            refreshUI();
        }

        function renderTransitTable() {
            const tbody = document.querySelector('#transitTable tbody');
            if (!tbody) return;
            tbody.innerHTML = '';

            let list = getFilteredData(db.transitVisas || []);
            list.sort((a, b) => (parseInt(b.id) || 0) - (parseInt(a.id) || 0));

            list.forEach(t => {
                const realIdx = db.transitVisas.findIndex(x => String(x.id) === String(t.id));
                const isPaid = t.paymentStatus === 'تم الدفع والاصدار';
                tbody.insertRow().innerHTML = `
                    <td><strong class="text-gold">#${t.id}</strong></td>
                    <td>${t.agent || '-'}</td>
                    <td><strong>${t.name}</strong></td>
                    <td>${t.passport}</td>
                    <td><span class="bg-zinc-800 px-2 py-0.5 rounded text-xs font-bold ${t.identity === 'زيارة' ? 'text-amber-300' : 'text-indigo-300'}">${t.identity}</span></td>
                    <td><strong class="text-zinc-200">${t.requestNo}</strong></td>
                    <td><strong class="text-emerald-400">${t.amount} AED</strong></td>
                    <td>
                        <select onchange="updateTransitPaymentStatus('${t.id}', this.value)" class="bg-zinc-900 border ${isPaid ? 'border-emerald-500 text-emerald-400' : 'border-red-500 text-red-400'} rounded-lg px-2.5 py-1 text-xs font-bold outline-none">
                            <option value="غير مدفوع" ${t.paymentStatus === 'غير مدفوع' ? 'selected' : ''}>غير مدفوع</option>
                            <option value="تم الدفع والاصدار" ${t.paymentStatus === 'تم الدفع والاصدار' ? 'selected' : ''}>تم الدفع والاصدار</option>
                        </select>
                    </td>
                    <td class="space-x-1 space-x-reverse">
                        <button onclick="editTransitVisa('${t.id}')" class="bg-sky-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i></button>
                        <button onclick="deleteTransitVisa(${realIdx})" class="bg-red-900 text-white px-2 py-1 rounded text-xs"><i class="fa-solid fa-trash"></i></button>
                    </td>
                `;
            });
        }

        function exportTransitExcel() {
            const list = getFilteredData(db.transitVisas || []).map(t => ({
                'رقم الفاتورة': t.id,
                'الوكيل': t.agent,
                'الاسم': t.name,
                'رقم الجواز': t.passport,
                'الهوية': t.identity,
                'رقم الطلب': t.requestNo,
                'المبلغ': t.amount,
                'حالة السداد': t.paymentStatus,
                'منفذ الإجراء': t.createdBy || 'النظام'
            }));
            const ws = XLSX.utils.json_to_sheet(list);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'تأشيرات_العبور');
            XLSX.writeFile(wb, `WadiBina_TransitVisas_${Date.now()}.xlsx`);
        }

        function renderFinancials() {
            if (!canModifyFinancialsOrAccounts()) return;
            const filteredPass = getFilteredData(db.passengers);
            const filteredCargo = getFilteredData(db.cargo);
            const filteredVouchers = getFilteredData(db.vouchers);
            const filteredDrivers = getFilteredData(db.drivers);

            const tRev = filteredPass.filter(p => p.payMethod === 'مدفوع').reduce((s, p) => s + (p.fare || 0), 0);
            const cRev = filteredCargo.filter(c => c.paymentStatus === 'مدفوع').reduce((s, c) => s + c.grandTotal, 0);
            const transitRev = getFilteredData(db.transitVisas || []).filter(t => t.paymentStatus === 'تم الدفع والاصدار').reduce((s, t) => s + (t.amount || 0), 0);
            
            const driversExp = filteredDrivers.reduce((s, d) => s + (d.totalExpenses || 0), 0);
            const vouchersExp = filteredVouchers.filter(v => v.type === 'صرف').reduce((s, v) => s + v.amount, 0);
            const totalExp = driversExp + vouchersExp;
            
            const rec = filteredVouchers.filter(v => v.type === 'قبض').reduce((s, v) => s + v.amount, 0);
            const netBox = (tRev + cRev + transitRev + rec) - totalExp;

            document.getElementById('finRevSum').innerText = `${tRev + cRev + transitRev} AED`;
            document.getElementById('finDriverExpSum').innerText = `${driversExp} AED`;
            document.getElementById('finExpensesSum').innerText = `${vouchersExp} AED`;
            document.getElementById('finNetBoxSum').innerText = `${netBox} AED`;

            renderFinancialDepartedTripsTable();
        }

        function renderFinancialDepartedTripsTable() {
            const tbody = document.querySelector('#finDepartedTripsTable tbody');
            if (!tbody) return;
            tbody.innerHTML = '';

            let departedTrips = (db.trips || []).filter(t => t.status === 'غادرت الرحلة');
            departedTrips.sort((a, b) => b.id.localeCompare(a.id));

            if (departedTrips.length === 0) {
                tbody.innerHTML = `<tr><td colspan="12" class="text-center text-zinc-400 py-5">لا توجد رحلات مغادرة مسجلة حالياً</td></tr>`;
                return;
            }

            departedTrips.forEach((trip, idx) => {
                const tripTickets = (db.passengers || []).filter(p => String(p.tripId) === String(trip.id));
                const tripCargo = (db.cargo || []).filter(c => String(c.tripId) === String(trip.id));

                const tktTotal = tripTickets.reduce((s, p) => s + (parseFloat(p.fare) || 0), 0);
                const tktPaid = tripTickets.filter(p => p.payMethod === 'مدفوع').reduce((s, p) => s + (parseFloat(p.fare) || 0), 0);

                const cargoTotal = tripCargo.reduce((s, c) => s + (parseFloat(c.grandTotal) || 0), 0);
                const cargoPaid = tripCargo.filter(c => c.paymentStatus === 'مدفوع').reduce((s, c) => s + (parseFloat(c.grandTotal) || 0), 0);

                const grandTotal = tktTotal + cargoTotal;
                const grandPaid = tktPaid + cargoPaid;
                const grandRemaining = grandTotal - grandPaid;

                const matchingDriverAccs = (db.drivers || []).filter(d => d.date === trip.date);
                const drvExp = matchingDriverAccs.reduce((s, d) => s + (parseFloat(d.totalExpenses) || 0), 0);
                const netTripProfit = grandPaid - drvExp;

                tbody.insertRow().innerHTML = `
                    <td><strong class="text-gold">#${departedTrips.length - idx}</strong></td>
                    <td><strong class="text-gold">${trip.date}</strong></td>
                    <td>${trip.route}</td>
                    <td>${trip.busInfo}</td>
                    <td><span class="bg-indigo-950 text-indigo-300 px-2 py-0.5 rounded-full text-xs font-bold">${tripTickets.length} تذاكر</span></td>
                    <td><span class="bg-amber-950 text-amber-300 px-2 py-0.5 rounded-full text-xs font-bold">${tripCargo.length} فواتير</span></td>
                    <td><strong>${grandTotal} AED</strong></td>
                    <td class="text-emerald-400 font-bold">${grandPaid} AED</td>
                    <td class="text-amber-400 font-bold">${grandRemaining} AED</td>
                    <td class="text-red-400 font-bold">${drvExp} AED</td>
                    <td class="font-black ${netTripProfit >= 0 ? 'text-emerald-400' : 'text-red-500'}">${netTripProfit} AED</td>
                    <td class="whitespace-nowrap">
                        <button onclick="openTripDetailsModal('${trip.id}', 'finance')" class="bg-gold text-black px-3 py-1.5 rounded-lg text-xs font-extrabold shadow hover:bg-gold-400">
                            <i class="fa-solid fa-folder-open ml-1"></i> عرض وإدارة حسابات الرحلة
                        </button>
                    </td>
                `;
            });
        }

        function handleSaveVoucher(e) {
            e.preventDefault();
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بإضافة سندات مالية!'); return; }
            const vData = {
                id: Date.now().toString(),
                type: document.getElementById('vType').value,
                date: document.getElementById('vDate').value || new Date().toISOString().split('T')[0],
                amount: parseFloat(document.getElementById('vAmount').value) || 0,
                receiver: document.getElementById('vReceiver').value || '-',
                desc: document.getElementById('vDesc').value,
                user: getCurrentUserName(),
                createdBy: getCurrentUserName(),
                branch: currentUser.branch || 'فرع عجمان'
            };
            db.vouchers.unshift(vData);
            saveDB();
            document.getElementById('voucherForm').reset();
            refreshUI();
        }

        function renderVouchersTable() {
            const tbody = document.querySelector('#vouchersTable tbody');
            if(!tbody) return;
            tbody.innerHTML = '';
            const filteredVouchers = getFilteredData(db.vouchers);
            filteredVouchers.forEach((v) => {
                const realIdx = db.vouchers.findIndex(x => x.id === v.id);
                tbody.insertRow().innerHTML = `
                    <td><span class="${v.type === 'قبض' ? 'text-emerald-400' : 'text-red-400'} font-bold">${v.type}</span></td>
                    <td>${v.date}</td>
                    <td><strong class="text-amber-300">${v.receiver || '-'}</strong></td>
                    <td>${v.desc}</td>
                    <td><strong>${v.amount} AED</strong></td>
                    <td>${v.branch || 'فرع عجمان'}</td>
                    <td><button onclick="deleteVoucher(${realIdx})" class="text-red-400 hover:text-red-300"><i class="fa-solid fa-trash"></i></button></td>
                `;
            });
        }

        function handleSaveDebtInvoice(e) {
            e.preventDefault();
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بإنشاء فواتير آجلة!'); return; }
            const subTotal = parseFloat(document.getElementById('debtInvSubTotal').value) || 0;
            const paidAmount = parseFloat(document.getElementById('debtInvPaidAmount').value) || 0;
            const netTotal = parseFloat(document.getElementById('debtInvNetTotal').value) || (subTotal - paidAmount);
            const nowStr = getFormattedDateTime();
            const author = getCurrentUserName();

            const debtData = {
                id: document.getElementById('debtInvNo').value,
                date: document.getElementById('debtInvDate').value || new Date().toISOString().split('T')[0],
                customerName: document.getElementById('debtInvCustomerName').value,
                customerPhone: document.getElementById('debtInvCustomerPhone').value,
                customerAddress: document.getElementById('debtInvCustomerAddress').value,
                subTotal: subTotal,
                paidAmount: paidAmount,
                netTotal: netTotal,
                branch: currentUser.branch || 'فرع عجمان',
                createdBy: author,
                createdAt: nowStr,
                auditLog: [{action: 'إنشاء فاتورة آجل', user: author, time: nowStr}]
            };
            db.debtInvoices.unshift(debtData);
            validateAndRepairDB();
            saveDB();
            document.getElementById('debtInvoiceForm').reset();
            switchFinancialSubTab('debts');
            renderDebtInvoicesTable();
            alert('تم إصدار الفاتورة الآجلة بنجاح!');
        }

        function renderDebtInvoicesTable() {
            const tbody = document.querySelector('#debtInvoicesTable tbody');
            if(!tbody) return;
            tbody.innerHTML = '';

            let sortedDebts = [...getFilteredData(db.debtInvoices)].sort((a, b) => (parseInt(b.id) || 0) - (parseInt(a.id) || 0));

            sortedDebts.forEach((d) => {
                const realIdx = db.debtInvoices.findIndex(x => String(x.id) === String(d.id));
                tbody.insertRow().innerHTML = `
                    <td><strong>#${d.id}</strong></td>
                    <td>${d.date}</td>
                    <td><strong>${d.customerName}</strong></td>
                    <td>${d.customerPhone}</td>
                    <td>${d.subTotal} AED</td>
                    <td class="text-emerald-400">${d.paidAmount} AED</td>
                    <td class="text-gold font-bold">${d.netTotal} AED</td>
                    <td>${d.branch || 'فرع عجمان'}</td>
                    <td class="space-x-1 space-x-reverse">
                        <button onclick="previewDebtInvImage('${d.id}')" class="bg-red-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-file-pdf"></i> PDF</button>
                        <button onclick="deleteDebtInv(${realIdx})" class="bg-red-900 text-white px-2 py-1 rounded text-xs"><i class="fa-solid fa-trash"></i></button>
                    </td>
                `;
            });
        }

        function previewTicketImage(id) {
            const tkt = db.passengers.find(x => String(x.id) === String(id));
            if(!tkt) return;
            currentPreviewTicket = tkt;
            document.getElementById('imgTicketCode').innerText = `#${tkt.id}`;
            try {
                JsBarcode("#ticketBarcode", String(tkt.id), { format: "CODE128", width: 2, height: 35, displayValue: false });
            } catch (err) {}

            document.getElementById('imgTktName').innerText = tkt.name;
            document.getElementById('imgTktPhone').innerText = tkt.phone;
            document.getElementById('imgTktPassport').innerText = tkt.passport || '-';
            document.getElementById('imgTktRoute').innerText = `${tkt.origin} → ${tkt.destination}`;
            document.getElementById('imgTktDate').innerText = tkt.date || '-';
            document.getElementById('imgTktTime').innerText = tkt.reportingTime || '4:00 عصراً';
            document.getElementById('imgTktFare').innerText = `${tkt.fare} AED`;
            document.getElementById('imgTktPayStatus').innerText = tkt.payMethod || 'مدفوع';
            const tktNotesBox = document.getElementById('imgTicketNotesBox');
            if (tktNotesBox) {
                if (tkt.notes && tkt.notes.trim() !== '') {
                    document.getElementById('imgTktNotes').innerText = tkt.notes;
                    tktNotesBox.classList.remove('hidden');
                } else {
                    tktNotesBox.classList.add('hidden');
                }
            }

            const extraBox = document.getElementById('imgTicketExtraBox');
            if(tkt.extraPassengers && tkt.extraPassengers.length > 0) {
                let html = '<div class="bg-slate-50 p-3 rounded-lg border border-slate-200 text-xs mb-4 space-y-1"><strong class="text-indigo-900 block">الركاب الإضافيون (بأرقام تذاكر مستقلة):</strong>';
                tkt.extraPassengers.forEach((ex, i) => {
                    html += `<div>• تذكرة <strong class="text-amber-700">#${ex.ticketNo || '-'}</strong> | ${i+1}. ${ex.name} (جواز: ${ex.passport || '-'})</div>`;
                });
                html += '</div>';
                extraBox.innerHTML = html;
            } else { extraBox.innerHTML = ''; }

            document.getElementById('ticketPreviewModal').classList.remove('hidden');
        }

        function previewCargoImage(id) {
            const cargo = db.cargo.find(x => String(x.id) === String(id));
            if(!cargo) return;
            currentPreviewCargo = cargo;
            document.getElementById('imgCargoCode').innerText = `#${cargo.id}`;
            document.getElementById('imgCargoSenderName').innerText = cargo.sender;
            document.getElementById('imgCargoSenderPhone').innerText = cargo.senderPhone;
            document.getElementById('imgCargoSenderAddress').innerText = cargo.senderAddress || 'عجمان';
            document.getElementById('imgCargoReceiverName').innerText = cargo.receiver;
            document.getElementById('imgCargoReceiverPhone').innerText = cargo.receiverPhone;
            document.getElementById('imgCargoReceiverAddress').innerText = cargo.receiverAddress || 'عدن';
            document.getElementById('imgCargoGrandTotal').innerText = `${cargo.grandTotal} AED`;
            document.getElementById('imgCargoPayStatus').innerText = cargo.paymentStatus || 'مدفوع';

            const trip = (db.trips || []).find(t => String(t.id) === String(cargo.tripId));
            document.getElementById('imgCargoTripInfo').innerText = trip ? `${trip.date !== '-' ? trip.date : ''} (${trip.route}) - ${trip.busInfo}` : 'شحن عام';
            const cargoNotesBox = document.getElementById('imgCargoNotesBox');
            if (cargoNotesBox) {
                if (cargo.notes && cargo.notes.trim() !== '') {
                    document.getElementById('imgCargoNotes').innerText = cargo.notes;
                    cargoNotesBox.classList.remove('hidden');
                } else {
                    cargoNotesBox.classList.add('hidden');
                }
            }

            const tbody = document.getElementById('imgCargoItemsTableBody');
            tbody.innerHTML = '';
            if (cargo.items && cargo.items.length > 0) {
                cargo.items.forEach((it, idx) => {
                    let rowTotal = (parseFloat(it.qty) || 1) * (parseFloat(it.price) || 0);
                    tbody.insertRow().innerHTML = `
                        <td class="border border-slate-300 p-2 text-center">${idx + 1}</td>
                        <td class="border border-slate-300 p-2 font-bold">${it.desc}</td>
                        <td class="border border-slate-300 p-2 text-center">${it.qty}</td>
                        <td class="border border-slate-300 p-2 text-left font-bold">${rowTotal} AED</td>
                    `;
                });
            }
            document.getElementById('cargoPreviewModal').classList.remove('hidden');
        }

        function previewDebtInvImage(id) {
            const d = db.debtInvoices.find(x => String(x.id) === String(id));
            if(!d) return;
            document.getElementById('imgDebtInvCode').innerText = `#${d.id}`;
            document.getElementById('imgDebtName').innerText = d.customerName;
            document.getElementById('imgDebtPhone').innerText = d.customerPhone;
            document.getElementById('imgDebtAddress').innerText = d.customerAddress;
            document.getElementById('imgDebtDate').innerText = d.date;
            document.getElementById('imgDebtSubTotal').innerText = d.subTotal;
            document.getElementById('imgDebtPaid').innerText = d.paidAmount;
            document.getElementById('imgDebtNetTotal').innerText = `${d.netTotal} AED`;
            document.getElementById('debtInvPreviewModal').classList.remove('hidden');
        }

        function openManifestModal() {
            document.getElementById('manifestFilterDate').value = new Date().toISOString().split('T')[0];
            renderPassengerManifestTable();
            document.getElementById('manifestModal').classList.remove('hidden');
        }

        function renderPassengerManifestTable() {
            const filterDate = document.getElementById('manifestFilterDate').value;
            document.getElementById('manifestActiveDateBadge').innerText = filterDate || 'الكل';
            document.getElementById('manifestIssueDate').innerText = new Date().toLocaleDateString('ar-EG');
            
            const filteredPass = getFilteredData(db.passengers);
            const list = filterDate ? filteredPass.filter(p => p.date === filterDate) : filteredPass;

            const tbody = document.getElementById('manifestTableBody');
            tbody.innerHTML = '';
            let totalPax = 0;
            let rowCounter = 0;

            list.forEach((p) => {
                totalPax += parseInt(p.passengerCount || 1);
                rowCounter++;

                // 1. عرض الراكب الرئيسي في صف مستقل
                tbody.insertRow().innerHTML = `
                    <td class="border border-slate-300 p-1.5 text-center">${rowCounter}</td>
                    <td class="border border-slate-300 p-1.5 font-bold">#${p.id}</td>
                    <td class="border border-slate-300 p-1.5 font-bold">${p.name}</td>
                    <td class="border border-slate-300 p-1.5 text-center"><span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[11px]">راكب أساسي</span></td>
                    <td class="border border-slate-300 p-1.5 font-bold">${p.phone || '-'}</td>
                    <td class="border border-slate-300 p-1.5">${p.passport || '-'}</td>
                    <td class="border border-slate-300 p-1.5">${p.origin} → ${p.destination}</td>
                    <td class="border border-slate-300 p-1.5 font-bold man-price-col">${p.fare} AED</td>
                    <td class="border border-slate-300 p-1.5 font-bold">${p.payMethod}</td>
                `;

                // 2. عرض كل راكب إضافي في صف منفصل برقم تذكرته المستقل واسم الراكب الأساسي مكان رقم الهاتف
                if (p.extraPassengers && p.extraPassengers.length > 0) {
                    p.extraPassengers.forEach((ex, exIdx) => {
                        rowCounter++;
                        const exTicketNo = ex.ticketNo || `${p.id}-${exIdx + 1}`;
                        tbody.insertRow().innerHTML = `
                            <td class="border border-slate-300 p-1.5 text-center bg-amber-50/60">${rowCounter}</td>
                            <td class="border border-slate-300 p-1.5 font-bold text-amber-800 bg-amber-50/60">#${exTicketNo}</td>
                            <td class="border border-slate-300 p-1.5 font-bold bg-amber-50/60">${ex.name}</td>
                            <td class="border border-slate-300 p-1.5 text-center bg-amber-50/60"><span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-bold text-[11px]">راكب إضافي</span></td>
                            <td class="border border-slate-300 p-1.5 font-bold text-indigo-900 bg-amber-50/60">الراكب الأساسي: ${p.name}</td>
                            <td class="border border-slate-300 p-1.5 bg-amber-50/60">${ex.passport || '-'}</td>
                            <td class="border border-slate-300 p-1.5 bg-amber-50/60">${p.origin} → ${p.destination}</td>
                            <td class="border border-slate-300 p-1.5 text-slate-500 man-price-col bg-amber-50/60">ضمن التذكرة #${p.id}</td>
                            <td class="border border-slate-300 p-1.5 font-bold bg-amber-50/60">${p.payMethod}</td>
                        `;
                    });
                }
            });
            document.getElementById('manifestTotalBookings').innerText = list.length;
            document.getElementById('manifestTotalPassengers').innerText = totalPax;
        }

        function printManifestPassenger(mode) {
            const priceCols = document.querySelectorAll('#manifestPrintArea .man-price-col');
            const sub = document.getElementById('manifestTypeSubtitle');
            if(mode === 'driver') {
                priceCols.forEach(c => c.style.display = 'none');
                sub.innerText = 'كشف ركاب الرحلة الرسمي (نسخة السائق - بدون أسعار)';
            } else {
                priceCols.forEach(c => c.style.display = '');
                sub.innerText = 'كشف ركاب الرحلة الرسمي (نسخة الإدارة المالية والمدراء)';
            }
            window.print();
            setTimeout(() => { priceCols.forEach(c => c.style.display = ''); }, 800);
        }

        function openCargoManifestModal() {
            document.getElementById('cargoManifestFilterDate').value = new Date().toISOString().split('T')[0];
            renderCargoManifestTable();
            document.getElementById('cargoManifestModal').classList.remove('hidden');
        }

        function renderCargoManifestTable() {
            const filterDate = document.getElementById('cargoManifestFilterDate').value;
            document.getElementById('cargoManifestActiveDateBadge').innerText = filterDate || 'الكل';
            document.getElementById('cargoManifestIssueDate').innerText = new Date().toLocaleDateString('ar-EG');
            
            const filteredCargo = getFilteredData(db.cargo);
            const list = filterDate ? filteredCargo.filter(c => c.date === filterDate) : filteredCargo;

            const tbody = document.getElementById('cargoManifestTableBody');
            tbody.innerHTML = '';
            let totalRev = 0;

            list.forEach((c, idx) => {
                totalRev += (c.grandTotal || 0);
                const itemsDesc = c.items ? c.items.map(it => `${it.desc} (${it.qty})`).join('، ') : '-';

                tbody.insertRow().innerHTML = `
                    <td class="border border-slate-300 p-1.5 text-center">${idx + 1}</td>
                    <td class="border border-slate-300 p-1.5 font-bold">#${c.id}</td>
                    <td class="border border-slate-300 p-1.5 font-bold">${c.sender || '-'}</td>
                    <td class="border border-slate-300 p-1.5">${c.senderPhone || '-'}</td>
                    <td class="border border-slate-300 p-1.5 font-bold">${c.receiver || '-'}</td>
                    <td class="border border-slate-300 p-1.5">${c.receiverPhone || '-'}</td>
                    <td class="border border-slate-300 p-1.5">${c.receiverAddress || 'عدن'}</td>
                    <td class="border border-slate-300 p-1.5 text-xs">${itemsDesc}</td>
                    <td class="border border-slate-300 p-1.5 font-bold cargo-price-col">${c.grandTotal} AED</td>
                    <td class="border border-slate-300 p-1.5 font-bold">${c.paymentStatus || '-'}</td>
                `;
            });
            document.getElementById('cargoManifestTotalInvoices').innerText = list.length;
            document.getElementById('cargoManifestTotalRevenue').innerText = `${totalRev} AED`;
        }

        function printManifestCargo(mode) {
            const priceCols = document.querySelectorAll('#cargoManifestPrintArea .cargo-price-col');
            const revBox = document.getElementById('cargoManifestRevBox');
            const sub = document.getElementById('cargoManifestTypeSubtitle');
            if(mode === 'driver') {
                priceCols.forEach(c => c.style.display = 'none');
                if(revBox) revBox.style.display = 'none';
                sub.innerText = 'كشف مانفيستو الشحن الرسمي (نسخة السائق - بدون أسعار)';
            } else {
                priceCols.forEach(c => c.style.display = '');
                if(revBox) revBox.style.display = '';
                sub.innerText = 'كشف مانفيستو الشحن الرسمي (نسخة الإدارة المالية)';
            }
            window.print();
            setTimeout(() => {
                priceCols.forEach(c => c.style.display = '');
                if(revBox) revBox.style.display = '';
            }, 800);
        }

        // ================= عرض تفاصيل الرحلة (التذاكر / فواتير الشحن + الإدارة المالية للرحلات المغادرة) =================
        let currentModalTripId = null;
        let currentModalTripMode = 'ops';

        function openTripDetailsModal(tripId, mode = 'ops') {
            const trip = (db.trips || []).find(t => String(t.id) === String(tripId));
            if (!trip) return;

            const isDeparted = trip.status === 'غادرت الرحلة';

            // الرحلات التي غادرت: تُعرض تذاكرها وفواتيرها في قسم الإدارة المالية للمدير العام والمحاسب ومحمود فقط
            if (isDeparted && !canModifyFinancialsOrAccounts()) {
                alert('عذراً، تذاكر وفواتير الرحلات التي غادرت متاحة للعرض في قسم الإدارة المالية للمدير العام والمحاسب ومحمود فقط!');
                return;
            }

            currentModalTripId = trip.id;
            currentModalTripMode = isDeparted ? 'finance' : mode;

            document.getElementById('tripDetailsModalTitle').innerText = `تفاصيل الرحلة: ${trip.route} (${trip.date !== '-' ? trip.date : 'بدون تاريخ'})`;
            document.getElementById('tripDetailsModalSub').innerText = `معلومات الباص والسائق: ${trip.busInfo} | الحالة: ${trip.status || 'مجدولة'}`;

            const departedFinanceBar = document.getElementById('departedTripFinanceAddBar');
            if (departedFinanceBar) {
                if (isDeparted && canModifyFinancialsOrAccounts()) {
                    departedFinanceBar.classList.remove('hidden');
                } else {
                    departedFinanceBar.classList.add('hidden');
                }
            }

            const tripTickets = (db.passengers || []).filter(p => String(p.tripId) === String(trip.id));
            const tripCargo = (db.cargo || []).filter(c => String(c.tripId) === String(trip.id));

            document.getElementById('tripBranchTktCount').innerText = tripTickets.length;
            document.getElementById('tripBranchCargoCount').innerText = tripCargo.length;

            const finBar = document.getElementById('tripFinancialSummaryBar');
            if (currentModalTripMode === 'finance') {
                finBar.classList.remove('hidden');
                const tktSum = tripTickets.reduce((s, p) => s + (parseFloat(p.fare) || 0), 0);
                const cargoSum = tripCargo.reduce((s, c) => s + (parseFloat(c.grandTotal) || 0), 0);
                const paidTkt = tripTickets.filter(p => p.payMethod === 'مدفوع').reduce((s, p) => s + (parseFloat(p.fare) || 0), 0);
                const paidCargo = tripCargo.filter(c => c.paymentStatus === 'مدفوع').reduce((s, c) => s + (parseFloat(c.grandTotal) || 0), 0);
                document.getElementById('tripFinTktTotal').innerText = `${tktSum} AED (مدفوع: ${paidTkt} AED)`;
                document.getElementById('tripFinCargoTotal').innerText = `${cargoSum} AED (مدفوع: ${paidCargo} AED)`;
                document.getElementById('tripFinGrandTotal').innerText = `${paidTkt + paidCargo} AED / ${tktSum + cargoSum} AED`;
            } else {
                finBar.classList.add('hidden');
            }

            renderTripBranchTables(trip, tripTickets, tripCargo, currentModalTripMode);
            switchTripDetailsBranch('tickets');
            document.getElementById('tripDetailsModal').classList.remove('hidden');
        }

        function openAddTicketForDepartedTrip() {
            if (!canModifyFinancialsOrAccounts() || !currentModalTripId) return;
            const tripId = currentModalTripId;
            closeModal('tripDetailsModal');
            resetPassengerForm();
            financeOverrideDepartedTripId = tripId;
            switchTab('passengers');
            populateTripsDropdown();
            document.getElementById('passTripSelect').value = tripId;
            onTripSelectedForTicket();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function openAddCargoForDepartedTrip() {
            if (!canModifyFinancialsOrAccounts() || !currentModalTripId) return;
            const tripId = currentModalTripId;
            closeModal('tripDetailsModal');
            resetCargoForm();
            financeOverrideDepartedTripId = tripId;
            switchTab('cargo');
            populateTripsDropdown();
            document.getElementById('cargoTripSelect').value = tripId;
            onTripSelectedForCargo();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function switchTripDetailsBranch(branch) {
            const btnTkt = document.getElementById('btnTripSubTickets');
            const btnCrg = document.getElementById('btnTripSubCargo');
            const boxTkt = document.getElementById('tripBranchTicketsContainer');
            const boxCrg = document.getElementById('tripBranchCargoContainer');

            if (branch === 'tickets') {
                btnTkt.className = "py-3 px-4 rounded-xl text-xs font-extrabold flex items-center justify-center gap-2 transition gold-gradient-bg text-black shadow";
                btnCrg.className = "py-3 px-4 rounded-xl text-xs font-extrabold flex items-center justify-center gap-2 transition bg-zinc-800 text-zinc-300 hover:text-gold border border-zinc-700";
                boxTkt.classList.remove('hidden');
                boxCrg.classList.add('hidden');
            } else {
                btnCrg.className = "py-3 px-4 rounded-xl text-xs font-extrabold flex items-center justify-center gap-2 transition gold-gradient-bg text-black shadow";
                btnTkt.className = "py-3 px-4 rounded-xl text-xs font-extrabold flex items-center justify-center gap-2 transition bg-zinc-800 text-zinc-300 hover:text-gold border border-zinc-700";
                boxCrg.classList.remove('hidden');
                boxTkt.classList.add('hidden');
            }
        }

        function renderTripBranchTables(trip, tripTickets, tripCargo, mode) {
            const isFinance = (mode === 'finance');
            const canEditFinance = isFinance && canModifyFinancialsOrAccounts();

            const tHead = document.getElementById('tripBranchTicketsHead');
            const tBody = document.getElementById('tripBranchTicketsBody');
            tHead.innerHTML = `
                <tr>
                    <th>رقم التذكرة</th>
                    <th>الراكب الرئيسي</th>
                    <th>الركاب الإضافيون</th>
                    <th>الهاتف</th>
                    <th>الجواز</th>
                    <th>المسار</th>
                    ${isFinance ? '<th>المبلغ</th>' : ''}
                    <th>حالة السداد</th>
                    <th>إجراءات</th>
                </tr>
            `;
            tBody.innerHTML = '';

            if (tripTickets.length === 0) {
                tBody.innerHTML = `<tr><td colspan="${isFinance ? 9 : 8}" class="text-center text-zinc-400 py-5">لا توجد تذاكر مسجلة في هذه الرحلة</td></tr>`;
            } else {
                tripTickets.forEach(p => {
                    const extraNames = (p.extraPassengers && p.extraPassengers.length > 0)
                        ? p.extraPassengers.map(ex => `<span class="text-amber-300 font-bold">#${ex.ticketNo || '-'}</span> ${ex.name}`).join('، ')
                        : '-';
                    tBody.insertRow().innerHTML = `
                        <td><strong class="text-gold">#${p.id}</strong></td>
                        <td><strong>${p.name}</strong></td>
                        <td><span class="text-[11px] text-zinc-300">${extraNames}</span></td>
                        <td>${p.phone || '-'}</td>
                        <td>${p.passport || '-'}</td>
                        <td>${p.origin} → ${p.destination}</td>
                        ${isFinance ? `<td><strong class="text-emerald-400">${p.fare} AED</strong></td>` : ''}
                        <td>
                            ${canEditFinance ? `
                                <select onchange="updatePassengerPaymentStatusFromModal('${p.id}', this.value)" class="bg-zinc-900 border ${p.payMethod === 'مدفوع' ? 'border-emerald-500 text-emerald-400' : 'border-amber-500 text-amber-300'} rounded-lg px-2 py-1 text-xs font-bold outline-none">
                                    <option value="مدفوع" ${p.payMethod === 'مدفوع' ? 'selected' : ''}>مدفوع</option>
                                    <option value="الدفع عند الباص" ${p.payMethod === 'الدفع عند الباص' ? 'selected' : ''}>الدفع عند الباص</option>
                                    <option value="مؤجل باليمن" ${p.payMethod === 'مؤجل باليمن' ? 'selected' : ''}>مؤجل باليمن</option>
                                </select>
                            ` : `<span class="px-2 py-0.5 rounded text-xs font-bold ${p.payMethod === 'مدفوع' ? 'bg-emerald-950 text-emerald-300' : 'bg-amber-950 text-amber-300'}">${p.payMethod}</span>`}
                        </td>
                        <td class="space-x-1 space-x-reverse whitespace-nowrap">
                            <button onclick="previewTicketImage('${p.id}')" class="bg-amber-600 text-black px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-ticket"></i> معاينة</button>
                            ${canEditFinance ? `<button onclick="closeModal('tripDetailsModal'); switchTab('passengers'); editPassenger('${p.id}');" class="bg-sky-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i> تعديل</button>` : ''}
                        </td>
                    `;
                });
            }

            const cHead = document.getElementById('tripBranchCargoHead');
            const cBody = document.getElementById('tripBranchCargoBody');
            cHead.innerHTML = `
                <tr>
                    <th>رقم الفاتورة</th>
                    <th>المرسل</th>
                    <th>المستلم وهاتفه</th>
                    <th>العنوان</th>
                    <th>الأصناف والعدد</th>
                    ${isFinance ? '<th>الإجمالي</th>' : ''}
                    <th>حالة السداد</th>
                    <th>إجراءات</th>
                </tr>
            `;
            cBody.innerHTML = '';

            if (tripCargo.length === 0) {
                cBody.innerHTML = `<tr><td colspan="${isFinance ? 8 : 7}" class="text-center text-zinc-400 py-5">لا توجد فواتير شحن مرتبطة بهذه الرحلة</td></tr>`;
            } else {
                tripCargo.forEach(c => {
                    const itemsDesc = c.items ? c.items.map(it => `${it.desc} (${it.qty})`).join('، ') : '-';
                    cBody.insertRow().innerHTML = `
                        <td><strong class="text-gold">#${c.id}</strong></td>
                        <td><strong>${c.sender}</strong> <span class="text-[11px] text-zinc-400">(${c.senderPhone})</span></td>
                        <td><strong>${c.receiver}</strong> <span class="text-[11px] text-zinc-400">(${c.receiverPhone})</span></td>
                        <td>${c.receiverAddress || 'عدن'}</td>
                        <td><span class="text-xs text-zinc-200">${itemsDesc}</span></td>
                        ${isFinance ? `<td><strong class="text-indigo-300">${c.grandTotal} AED</strong></td>` : ''}
                        <td>
                            ${canEditFinance ? `
                                <select onchange="updateCargoPaymentStatusFromModal('${c.id}', this.value)" class="bg-zinc-900 border ${c.paymentStatus === 'مدفوع' ? 'border-emerald-500 text-emerald-400' : 'border-amber-500 text-amber-300'} rounded-lg px-2 py-1 text-xs font-bold outline-none">
                                    <option value="مدفوع" ${c.paymentStatus === 'مدفوع' ? 'selected' : ''}>مدفوع</option>
                                    <option value="أجل بالامارات" ${c.paymentStatus === 'أجل بالامارات' ? 'selected' : ''}>أجل بالامارات</option>
                                    <option value="الدفع باليمن" ${c.paymentStatus === 'الدفع باليمن' ? 'selected' : ''}>الدفع باليمن</option>
                                    <option value="مؤجل باليمن" ${c.paymentStatus === 'مؤجل باليمن' ? 'selected' : ''}>مؤجل باليمن</option>
                                </select>
                            ` : `<span class="px-2 py-0.5 rounded text-xs font-bold ${c.paymentStatus === 'مدفوع' ? 'bg-emerald-950 text-emerald-300' : 'bg-amber-950 text-amber-300'}">${c.paymentStatus}</span>`}
                        </td>
                        <td class="space-x-1 space-x-reverse whitespace-nowrap">
                            <button onclick="previewCargoImage('${c.id}')" class="bg-indigo-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-file-invoice"></i> معاينة</button>
                            ${canEditFinance ? `<button onclick="closeModal('tripDetailsModal'); switchTab('cargo'); editCargo('${c.id}');" class="bg-sky-600 text-white px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i> تعديل</button>` : ''}
                        </td>
                    `;
                });
            }
        }

        function updatePassengerPaymentStatusFromModal(tktId, newStatus) {
            updatePassengerPaymentStatus(tktId, newStatus);
            if (currentModalTripId) openTripDetailsModal(currentModalTripId, currentModalTripMode);
        }

        function updateCargoPaymentStatusFromModal(cargoId, newStatus) {
            updateCargoPaymentStatus(cargoId, newStatus);
            if (currentModalTripId) openTripDetailsModal(currentModalTripId, currentModalTripMode);
        }

        // ================= إدارة المستخدمين =================
        function renderUsersTable() {
            const tbody = document.querySelector('#usersTable tbody');
            if(!tbody) return;
            tbody.innerHTML = '';
            const users = JSON.parse(localStorage.getItem('WADI_BINA_USERS')) || DEFAULT_USERS;
            users.forEach((u, idx) => {
                let roleLabel = '';
                if (u.role === 'مدير عام' || u.username === 'محمود') roleLabel = '<span class="text-gold font-bold">👑 مدير عام (كل الأفرع والصلاحيات)</span>';
                else if (u.role === 'محاسب') roleLabel = '<span class="text-emerald-400 font-bold">🧮 محاسب (المالية والرواتب والسائقين)</span>';
                else if (u.role === 'مدير فرع') roleLabel = '<span class="text-amber-300 font-bold">⭐ مدير فرع</span>';
                else roleLabel = '<span class="text-zinc-300">👤 موظف</span>';

                tbody.insertRow().innerHTML = `
                    <td><strong>${u.username}</strong></td>
                    <td><code class="text-amber-400 bg-zinc-900 px-2 py-0.5 rounded">${u.password}</code></td>
                    <td>${roleLabel}</td>
                    <td><span class="bg-indigo-950 text-indigo-300 px-2 py-0.5 rounded text-xs font-bold">${u.branch || 'فرع عجمان'}</span></td>
                    <td class="space-x-1 space-x-reverse">
                        <button onclick="editUser('${u.username}')" class="bg-amber-600 text-black px-2 py-1 rounded text-xs font-bold"><i class="fa-solid fa-pen"></i> تعديل</button>
                        ${u.username !== 'محمود' ? `<button onclick="deleteUser(${idx})" class="bg-red-900 text-white px-2 py-1 rounded text-xs"><i class="fa-solid fa-trash"></i></button>` : ''}
                    </td>
                `;
            });
        }

        function handleSaveUser(e) {
            e.preventDefault();
            if (!canModifyFinancialsOrAccounts()) { alert('غير مصرح لك بإدارة المستخدمين!'); return; }
            const origName = document.getElementById('userEditOriginalName').value;
            const username = document.getElementById('manageUsername').value.trim();
            const password = document.getElementById('managePassword').value.trim();
            const role = document.getElementById('manageRole').value;
            const branch = document.getElementById('manageBranch').value;

            let users = JSON.parse(localStorage.getItem('WADI_BINA_USERS')) || DEFAULT_USERS;
            if (origName) {
                const idx = users.findIndex(u => u.username === origName);
                if (idx !== -1) {
                    users[idx].username = username;
                    users[idx].password = password;
                    users[idx].role = role;
                    users[idx].branch = branch;
                }
            } else {
                users.push({ username, password, role, branch });
            }
            localStorage.setItem('WADI_BINA_USERS', JSON.stringify(users));
            if(useFirebase && rtdb) { set(ref(rtdb, 'systemUsers'), users); }
            resetUserForm();
            renderUsersTable();
            alert('تم حفظ بيانات المستخدم والصلاحيات بنجاح!');
        }

        function editUser(username) {
            if (!canModifyFinancialsOrAccounts()) return;
            const users = JSON.parse(localStorage.getItem('WADI_BINA_USERS')) || DEFAULT_USERS;
            const u = users.find(x => x.username === username);
            if(!u) return;
            document.getElementById('userEditOriginalName').value = u.username;
            document.getElementById('manageUsername').value = u.username;
            document.getElementById('managePassword').value = u.password;
            document.getElementById('manageRole').value = u.role || 'موظف';
            document.getElementById('manageBranch').value = u.branch || 'فرع عجمان';
            document.getElementById('userSubmitBtn').innerText = 'حفظ تعديلات المستخدم';
        }

        function resetUserForm() {
            document.getElementById('userForm').reset();
            document.getElementById('userEditOriginalName').value = '';
            document.getElementById('userSubmitBtn').innerText = 'إضافة مستخدم جديد';
        }

        function deleteUser(idx) {
            if (!canModifyFinancialsOrAccounts()) return;
            let users = JSON.parse(localStorage.getItem('WADI_BINA_USERS')) || DEFAULT_USERS;
            users.splice(idx, 1);
            localStorage.setItem('WADI_BINA_USERS', JSON.stringify(users));
            if(useFirebase && rtdb) { set(ref(rtdb, 'systemUsers'), users); }
            renderUsersTable();
        }

        function deletePassenger(idx) {
            const item = db.passengers[idx];
            if (item && item.tripId) {
                const trip = db.trips.find(t => String(t.id) === String(item.tripId));
                if (!isMahmoud() && trip && trip.status === 'غادرت الرحلة' && !canModifyFinancialsOrAccounts()) {
                    alert('عذراً، بعد مغادرة الرحلة لا يمكن حذف التذكرة إلا من الإدارة المالية!');
                    return;
                }
            }
            db.passengers.splice(idx, 1);
            validateAndRepairDB();
            saveDB(true);
            refreshUI();
        }

        function deleteCargo(idx) {
            const item = db.cargo[idx];
            if (item && item.tripId) {
                const trip = db.trips.find(t => String(t.id) === String(item.tripId));
                if (!isMahmoud() && trip && trip.status === 'غادرت الرحلة' && !canModifyFinancialsOrAccounts()) {
                    alert('عذراً، بعد مغادرة الرحلة لا يمكن حذف الفاتورة إلا من الإدارة المالية!');
                    return;
                }
            }
            db.cargo.splice(idx, 1);
            validateAndRepairDB();
            saveDB(true);
            refreshUI();
        }

        function deleteVoucher(idx) {
            if (!canModifyFinancialsOrAccounts()) return;
            db.vouchers.splice(idx, 1);
            saveDB();
            refreshUI();
        }

        function deleteDebtInv(idx) {
            if (!canModifyFinancialsOrAccounts()) return;
            db.debtInvoices.splice(idx, 1);
            validateAndRepairDB();
            saveDB();
            renderDebtInvoicesTable();
        }

        function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

        function exportBackupJSON() {
            const dataStr = "data:text/json;charset=utf-8," + encodeURIComponent(JSON.stringify(db, null, 2));
            const a = document.createElement('a');
            a.setAttribute("href", dataStr);
            a.setAttribute("download", `WadiBina_Backup_${new Date().toISOString().slice(0,10)}.json`);
            document.body.appendChild(a);
            a.click();
            a.remove();
        }

        function importBackupJSON(e) {
            const file = e.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function(evt) {
                try {
                    const parsed = JSON.parse(evt.target.result);
                    if (parsed) {
                        db = parsed;
                        validateAndRepairDB();
                        saveDB();
                        refreshUI();
                        alert('تم استرجاع النسخة الاحتياطية JSON بنجاح!');
                    }
                } catch (err) { alert('ملف غير صالح!'); }
            };
            reader.readAsText(file);
        }

        async function importBackupPDF(e) {
            const file = e.target.files[0];
            if(!file) return;
            try {
                const arrayBuffer = await file.arrayBuffer();
                const pdf = await pdfjsLib.getDocument({ data: arrayBuffer }).promise;
                let fullText = '';
                for(let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                    const page = await pdf.getPage(pageNum);
                    const textContent = await page.getTextContent();
                    fullText += textContent.items.map(it => it.str).join(' ') + '\n';
                }

                let addedCount = 0;
                const lines = fullText.split(/#(?=\d+)/);
                lines.forEach(segment => {
                    const match = segment.match(/^(\d+)\s+([^\d]+?)\s+(\d{7,15})/);
                    if(match) {
                        const id = match[1];
                        const name = match[2].trim();
                        const phone = match[3];
                        if(!db.passengers.some(p => String(p.id) === String(id))) {
                            db.passengers.push({
                                id: id, agent: 'مستعاد من PDF', name: name, phone: phone, passport: '-', passengerCount: 1, extraPassengers: [],
                                origin: 'عجمان', destination: 'عدن', date: new Date().toISOString().split('T')[0], reportingTime: '4:00 عصراً', fare: 350, payMethod: 'مدفوع', branch: 'فرع عجمان', createdBy: 'مستعاد من PDF'
                            });
                            addedCount++;
                        }
                    }
                });

                if(addedCount > 0) {
                    validateAndRepairDB();
                    saveDB();
                    refreshUI();
                    alert(`تم استعادة ودمج ${addedCount} سجل بنجاح!`);
                } else { alert('تم مسح الملف بنجاح. لم يتم العثور على سجلات جديدة مفقودة.'); }
            } catch(err) { alert('حدث خطأ أثناء قراءة ملف PDF.'); }
        }

        function exportExcel(type) {
            let data = type === 'passengers' ? getFilteredData(db.passengers) : getFilteredData(db.cargo);
            const ws = XLSX.utils.json_to_sheet(data);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, type);
            XLSX.writeFile(wb, `WadiBina_${type}_${Date.now()}.xlsx`);
        }

        // ================= إشعارات واتساب متقدمة وطباعة حرارية وإغلاق الصندوق =================
        function sendTripReminderWhatsApp() {
            if (!currentPreviewTicket) return;
            const t = currentPreviewTicket;
            const phone = formatPhoneForWhatsApp(t.phone);
            if (!phone) { alert('رقم هاتف الراكب غير صالح!'); return; }
            const msg = `مرحباً أ/ ${t.name}\nتذكير بموعد رحلتكم مع *شركة وادي بناء للنقل الدولي*:\n- رقم البوليصة: #${t.id}\n- المسار: من ${t.origin} إلى ${t.destination}\n- تاريخ الرحلة: ${t.date}\n- وقت الحضور: ${t.reportingTime}\nنتمنى لكم رحلة سعيدة وآمنة.`;
            window.open(`https://wa.me/${phone}?text=${encodeURIComponent(msg)}`, '_blank');
        }

        function sendCargoReceiverWhatsApp() {
            if (!currentPreviewCargo) return;
            const c = currentPreviewCargo;
            const phone = formatPhoneForWhatsApp(c.receiverPhone);
            if (!phone) { alert('رقم هاتف المستلم غير صالح!'); return; }
            const itemsSummary = (c.items || []).map(i => `${i.desc} (${i.qty})`).join('، ');
            const msg = `مرحباً أ/ ${c.receiver}\nإشعار شحنة صادرة باسمكم عبر *شركة وادي بناء للنقل الدولي*:\n- رقم الفاتورة: #${c.id}\n- المرسل: ${c.sender}\n- الوجهة: ${c.receiverAddress}\n- المحتويات: ${itemsSummary}\n- حالة السداد: ${c.paymentStatus}\nسنتواصل معكم فور وصول الشحنة.`;
            window.open(`https://wa.me/${phone}?text=${encodeURIComponent(msg)}`, '_blank');
        }

        function printThermalReceipt(type) {
            let receiptHtml = '';
            if (type === 'ticket' && currentPreviewTicket) {
                const t = currentPreviewTicket;
                const extraStr = (t.extraPassengers && t.extraPassengers.length > 0)
                    ? `<hr style="border-top:1px dashed #000"><div><b>الركاب الإضافيون:</b></div>` + t.extraPassengers.map(ex => `<div>• #${ex.ticketNo || '-'} - ${ex.name}</div>`).join('')
                    : '';
                receiptHtml = `
                    <div style="text-align:center;font-weight:bold;font-size:15px;">شركة وادي بناء للنقل الدولي</div>
                    <div style="text-align:center;font-size:11px;margin-bottom:6px;">إيصال تذكرة سفر ركاب</div>
                    <hr style="border-top:1px dashed #000">
                    <div><b>رقم التذكرة:</b> #${t.id}</div>
                    <div><b>الراكب:</b> ${t.name}</div>
                    <div><b>الهاتف:</b> ${t.phone}</div>
                    <div><b>الجواز:</b> ${t.passport || '-'}</div>
                    <div><b>المسار:</b> ${t.origin} ➔ ${t.destination}</div>
                    <div><b>التاريخ:</b> ${t.date}</div>
                    <div><b>الحضور:</b> ${t.reportingTime}</div>
                    ${t.notes ? `<div><b>ملاحظات:</b> ${t.notes}</div>` : ''}
                    ${extraStr}
                    <hr style="border-top:1px dashed #000">
                    <div style="font-size:14px;"><b>المبلغ:</b> ${t.fare} AED</div>
                    <div><b>حالة السداد:</b> ${t.payMethod}</div>
                    <hr style="border-top:1px dashed #000">
                    <div style="text-align:center;font-size:10px;">عجمان: 0508200749 | عدن: 0783424999</div>
                `;
            } else if (type === 'cargo' && currentPreviewCargo) {
                const c = currentPreviewCargo;
                const itemsHtml = (c.items || []).map(it => `<div>• ${it.desc} × ${it.qty} = ${(it.qty * it.price)} AED</div>`).join('');
                receiptHtml = `
                    <div style="text-align:center;font-weight:bold;font-size:15px;">شركة وادي بناء للنقل الدولي</div>
                    <div style="text-align:center;font-size:11px;margin-bottom:6px;">إيصال استلام أمتعة وبضائع</div>
                    <hr style="border-top:1px dashed #000">
                    <div><b>رقم الفاتورة:</b> #${c.id}</div>
                    <div><b>التاريخ:</b> ${c.date}</div>
                    <div><b>المرسل:</b> ${c.sender} (${c.senderPhone})</div>
                    <div><b>المستلم:</b> ${c.receiver} (${c.receiverPhone})</div>
                    <div><b>الوجهة:</b> ${c.receiverAddress}</div>
                    <hr style="border-top:1px dashed #000">
                    <div><b>الأصناف:</b></div>
                    ${itemsHtml}
                    <hr style="border-top:1px dashed #000">
                    <div style="font-size:14px;"><b>الإجمالي:</b> ${c.grandTotal} AED</div>
                    <div><b>السداد:</b> ${c.paymentStatus}</div>
                    ${c.notes ? `<div><b>ملاحظات:</b> ${c.notes}</div>` : ''}
                    <hr style="border-top:1px dashed #000">
                    <div style="text-align:center;font-size:10px;">شكراً لاختياركم وادي بناء للنقل الدولي</div>
                `;
            } else return;

            const win = window.open('', '_blank', 'width=340,height=600');
            win.document.write(`<html dir="rtl"><head><title>إيصال حراري 80mm</title><style>body{font-family:Tahoma,Arial,sans-serif;width:74mm;margin:0 auto;padding:6px;font-size:12px;line-height:1.5;color:#000;}@media print{@page{size:80mm auto;margin:2mm;}}</style></head><body>${receiptHtml}<script>window.onload=function(){window.print();setTimeout(()=>window.close(),500);}<\/script></body></html>`);
            win.document.close();
        }

        function renderDailyCashClosingReport() {
            const dateInput = document.getElementById('dailyCloseDate');
            if (!dateInput) return;
            const targetDate = dateInput.value || new Date().toISOString().split('T')[0];

            const passList = getFilteredData(db.passengers || []).filter(p => p.date === targetDate && p.payMethod === 'مدفوع');
            const cargoList = getFilteredData(db.cargo || []).filter(c => c.date === targetDate && c.paymentStatus === 'مدفوع');
            const transitList = getFilteredData(db.transitVisas || []).filter(t => (t.createdAt || '').startsWith(targetDate) && t.paymentStatus === 'تم الدفع والاصدار');
            const vouchersIn = getFilteredData(db.vouchers || []).filter(v => v.date === targetDate && v.type === 'قبض');
            const vouchersOut = getFilteredData(db.vouchers || []).filter(v => v.date === targetDate && v.type === 'صرف');
            const driversOut = getFilteredData(db.drivers || []).filter(d => d.date === targetDate);

            const tktSum = passList.reduce((s, p) => s + (parseFloat(p.fare) || 0), 0);
            const crgSum = cargoList.reduce((s, c) => s + (parseFloat(c.grandTotal) || 0), 0);
            const otherInSum = transitList.reduce((s, t) => s + (parseFloat(t.amount) || 0), 0) + vouchersIn.reduce((s, v) => s + (parseFloat(v.amount) || 0), 0);
            const totalOutSum = vouchersOut.reduce((s, v) => s + (parseFloat(v.amount) || 0), 0) + driversOut.reduce((s, d) => s + (parseFloat(d.totalExpenses) || 0), 0);
            const netCash = (tktSum + crgSum + otherInSum) - totalOutSum;

            if (document.getElementById('dcTicketsPaid')) document.getElementById('dcTicketsPaid').innerText = `${tktSum} AED`;
            if (document.getElementById('dcCargoPaid')) document.getElementById('dcCargoPaid').innerText = `${crgSum} AED`;
            if (document.getElementById('dcOtherIn')) document.getElementById('dcOtherIn').innerText = `${otherInSum} AED`;
            if (document.getElementById('dcTotalOut')) document.getElementById('dcTotalOut').innerText = `${totalOutSum} AED`;
            if (document.getElementById('dcNetCash')) document.getElementById('dcNetCash').innerText = `${netCash} AED`;
        }

        function exportDailyClosingPDF() {
            const targetDate = (document.getElementById('dailyCloseDate') || {}).value || new Date().toISOString().split('T')[0];
            exportToPDF('dailyClosingCaptureArea', `WadiBina_DailyClosing_${targetDate}_`);
        }

        const _origRenderFinancials = renderFinancials;
        renderFinancials = function() {
            _origRenderFinancials();
            renderDailyCashClosingReport();
        };

        // ربط الدوال بالـ window للعمل مع onclick
        window.handleLogin = handleLogin;
        window.handleLogout = handleLogout;
        window.toggleLanguage = toggleLanguage;
        window.openChangePasswordModal = openChangePasswordModal;
        window.handleUserChangePassword = handleUserChangePassword;
        window.switchTab = switchTab;
        window.switchFinancialSubTab = switchFinancialSubTab;
        window.refreshUI = refreshUI;
        window.handleGlobalSearch = handleGlobalSearch;
        window.resetGlobalSearch = resetGlobalSearch;
        window.onEmpRoleTypeChange = onEmpRoleTypeChange;
        window.handleSaveEmployee = handleSaveEmployee;
        window.editEmployee = editEmployee;
        window.resetEmployeeForm = resetEmployeeForm;
        window.deleteEmployee = deleteEmployee;
        window.handleSaveAdvance = handleSaveAdvance;
        window.handleCashReceiptForEmployee = handleCashReceiptForEmployee;
        window.calculateDriverNet = calculateDriverNet;
        window.handleSaveDriverAccount = handleSaveDriverAccount;
        window.previewDriverAccount = previewDriverAccount;
        window.editDriverAccount = editDriverAccount;
        window.resetDriverForm = resetDriverForm;
        window.deleteDriverAccount = deleteDriverAccount;
        window.handleSaveTrip = handleSaveTrip;
        window.editTrip = editTrip;
        window.markTripDeparted = markTripDeparted;
        window.resetTripForm = resetTripForm;
        window.openManifestForTrip = openManifestForTrip;
        window.deleteTrip = deleteTrip;
        window.openTripDetailsModal = openTripDetailsModal;
        window.switchTripDetailsBranch = switchTripDetailsBranch;
        window.openAddTicketForDepartedTrip = openAddTicketForDepartedTrip;
        window.openAddCargoForDepartedTrip = openAddCargoForDepartedTrip;
        window.updatePassengerPaymentStatusFromModal = updatePassengerPaymentStatusFromModal;
        window.updateCargoPaymentStatusFromModal = updateCargoPaymentStatusFromModal;
        window.onTripSelectedForTicket = onTripSelectedForTicket;
        window.onTripSelectedForCargo = onTripSelectedForCargo;
        window.updateReportingTimeAutomatically = updateReportingTimeAutomatically;
        window.onPassengerCountChanged = onPassengerCountChanged;
        window.handleSavePassenger = handleSavePassenger;
        window.editPassenger = editPassenger;
        window.resetPassengerForm = resetPassengerForm;
        window.updatePassengerPaymentStatus = updatePassengerPaymentStatus;
        window.deletePassenger = deletePassenger;
        window.previewTicketImage = previewTicketImage;
        window.addCargoItemRow = addCargoItemRow;
        window.calculateCargoTotal = calculateCargoTotal;
        window.handleSaveCargo = handleSaveCargo;
        window.editCargo = editCargo;
        window.resetCargoForm = resetCargoForm;
        window.updateCargoPaymentStatus = updateCargoPaymentStatus;
        window.deleteCargo = deleteCargo;
        window.previewCargoImage = previewCargoImage;
        window.onTransitIdentityChange = onTransitIdentityChange;
        window.handleSaveTransit = handleSaveTransit;
        window.updateTransitPaymentStatus = updateTransitPaymentStatus;
        window.editTransitVisa = editTransitVisa;
        window.resetTransitForm = resetTransitForm;
        window.deleteTransitVisa = deleteTransitVisa;
        window.exportTransitExcel = exportTransitExcel;
        window.handleSaveVoucher = handleSaveVoucher;
        window.deleteVoucher = deleteVoucher;
        window.handleSaveDebtInvoice = handleSaveDebtInvoice;
        window.previewDebtInvImage = previewDebtInvImage;
        window.deleteDebtInv = deleteDebtInv;
        window.openManifestModal = openManifestModal;
        window.renderPassengerManifestTable = renderPassengerManifestTable;
        window.printManifestPassenger = printManifestPassenger;
        window.openCargoManifestModal = openCargoManifestModal;
        window.renderCargoManifestTable = renderCargoManifestTable;
        window.printManifestCargo = printManifestCargo;
        window.handleSaveUser = handleSaveUser;
        window.editUser = editUser;
        window.resetUserForm = resetUserForm;
        window.deleteUser = deleteUser;
        window.closeModal = closeModal;
        window.exportToPDF = exportToPDF;
        window.exportMultiPagePDF = exportMultiPagePDF;
        window.exportSystemBackupPDF = exportSystemBackupPDF;
        window.downloadCapturedImage = downloadCapturedImage;
        window.downloadTicketImageWithWhatsAppPrompt = downloadTicketImageWithWhatsAppPrompt;
        window.downloadCargoImageWithWhatsAppPrompt = downloadCargoImageWithWhatsAppPrompt;
        window.exportBackupJSON = exportBackupJSON;
        window.importBackupJSON = importBackupJSON;
        window.importBackupPDF = importBackupPDF;
        window.exportExcel = exportExcel;
        window.toggleDeviceLayoutMode = toggleDeviceLayoutMode;
        window.toggleSidebar = toggleSidebar;
        window.sendTripReminderWhatsApp = sendTripReminderWhatsApp;
        window.sendCargoReceiverWhatsApp = sendCargoReceiverWhatsApp;
        window.printThermalReceipt = printThermalReceipt;
        window.renderDailyCashClosingReport = renderDailyCashClosingReport;
        window.exportDailyClosingPDF = exportDailyClosingPDF;
    </script>
</body>
</html>
