/*
 * CPI i18n — makes Bangla mode show Bangla only.
 *
 * Most UI text already switches through tr('বাংলা','English') in app.js.
 * This file covers what tr() cannot: English values that come from data or
 * fixed lists (payment methods, designations, technologies, statuses ...)
 * and the printable receipt / ID card / document slip.
 *
 * Translations were produced with Google Translate (en → bn) and corrected
 * by hand where the machine wording was wrong for this context.
 *
 * In Bangla mode every rendered text node, placeholder/title/aria-label and
 * <option> is matched against DICT — the whole text, or each part between
 * " · ", " / ", " • ", ": " separators — so names, IDs and numbers stay as typed.
 * Stored data is never changed; <option>s keep their English value.
 */
(function () {
  'use strict';

  const DICT = {
    // Institute & navigation
    'CPI': 'সিপিআই',
    'M&T': 'এমঅ্যান্ডটি',
    'M & T': 'এমঅ্যান্ডটি',
    'CPI Management & Technology': 'সিপিআই ম্যানেজমেন্ট অ্যান্ড টেকনোলজি',
    'CPI MANAGEMENT & TECHNOLOGY': 'সিপিআই ম্যানেজমেন্ট অ্যান্ড টেকনোলজি',
    'MANAGEMENT & TECHNOLOGY': 'ম্যানেজমেন্ট অ্যান্ড টেকনোলজি',
    'CPI Management': 'সিপিআই ম্যানেজমেন্ট',
    '& Technology': 'অ্যান্ড টেকনোলজি',
    'CPI M&T · GRADUATE NETWORK': 'সিপিআই এমঅ্যান্ডটি · গ্র্যাজুয়েট নেটওয়ার্ক',
    'GRADUATE NETWORK': 'গ্র্যাজুয়েট নেটওয়ার্ক',
    'Admin navigation': 'অ্যাডমিন নেভিগেশন',
    'Menu': 'মেনু',
    'Settings': 'সেটিংস',
    'Close': 'বন্ধ করুন',
    'Reminder': 'রিমাইন্ডার',
    'Student Fee Ledger': 'শিক্ষার্থী ফি লেজার',
    'Optional': 'ঐচ্ছিক',
    'Photo': 'ছবি',
    'SMS message': 'এসএমএস মেসেজ',
    'Edit role name': 'রোলের নাম এডিট',
    'Delete role': 'রোল ডিলিট',
    'Closed day: enable classes first': 'বন্ধের দিন: আগে ক্লাস চালু করুন',
    'e.g. Exam Office / Rack-2 / File-17': 'যেমন: পরীক্ষা অফিস / র‍্যাক-২ / ফাইল-১৭',
    'e.g. Government holiday, Special class': 'যেমন: সরকারি ছুটি, বিশেষ ক্লাস',
    'https://your-domain.com/receipts/...': 'https://আপনার-ডোমেইন/receipts/...',
    'CSV': 'সিএসভি',
    'GPA': 'জিপিএ',
    'GPA (0.00–4.00)': 'জিপিএ (০.০০–৪.০০)',
    'ST ID': 'এসটি আইডি',
    'ID': 'আইডি',
    'BDT': '৳',

    // Users & roles (default user names, audit log)
    'Super Admin': 'সুপার অ্যাডমিন',
    'Admin': 'অ্যাডমিন',
    'Accounts Officer': 'অ্যাকাউন্টস অফিসার',
    'Admission Officer': 'অ্যাডমিশন অফিসার',
    'Teacher': 'শিক্ষক',
    'User': 'ইউজার',
    // role keys that appear in the permission audit log
    'super': 'সুপার অ্যাডমিন',
    'admin': 'অ্যাডমিন',
    'accounts': 'অ্যাকাউন্টস',
    'admission': 'অ্যাডমিশন',
    'teacher': 'শিক্ষক',
    'View': 'দেখা',
    'Add': 'যোগ',
    'Edit': 'এডিট',
    'Delete/Void': 'ডিলিট/বাতিল',
    'Export': 'এক্সপোর্ট',
    'Role permissions changed': 'রোলের অনুমতি পরিবর্তিত',
    'Personal permissions changed': 'ব্যক্তিগত অনুমতি পরিবর্তিত',
    'Created custom role': 'কাস্টম রোল তৈরি',
    'Renamed custom role': 'কাস্টম রোলের নাম পরিবর্তন',
    'Custom role deleted': 'কাস্টম রোল মুছে ফেলা হয়েছে',
    'Custom permission role': 'কাস্টম অনুমতি রোল',
    'Super Admin-defined role': 'সুপার অ্যাডমিন নির্ধারিত রোল',

    // Technologies
    'Civil Technology': 'সিভিল টেকনোলজি',
    'Electrical Technology': 'ইলেকট্রিক্যাল টেকনোলজি',
    'Computer Technology': 'কম্পিউটার টেকনোলজি',
    'Mechanical Technology': 'মেকানিক্যাল টেকনোলজি',
    'Mechatronics Technology': 'মেকাট্রনিক্স টেকনোলজি',
    'Automobile Technology': 'অটোমোবাইল টেকনোলজি',
    'Garments Design & Pattern Making': 'গার্মেন্টস ডিজাইন অ্যান্ড প্যাটার্ন মেকিং',
    'Civil': 'সিভিল',
    'Elec.': 'ইলেক.',
    'Comp.': 'কম্পি.',
    'Mech.': 'মেকা.',
    'Mecat.': 'মেকাট্রো.',
    'Auto.': 'অটো.',
    'Garm.': 'গার্মে.',

    // Payments & invoices
    'Cash': 'ক্যাশ',
    'Bank Transfer': 'ব্যাংক ট্রান্সফার',
    'bKash': 'বিকাশ',
    'Nagad': 'নগদ',
    'Card': 'কার্ড',
    'Other': 'অন্যান্য',
    'Salary Adjustment': 'বেতন সমন্বয়',
    'Paid': 'পরিশোধিত',
    'Partial': 'আংশিক',
    'Unpaid': 'বকেয়া',
    'Paid at expense entry': 'ব্যয় এন্ট্রির সময় পরিশোধিত',
    'Inventory purchase payment': 'ইনভেন্টরি ক্রয়ের পেমেন্ট',
    'Marketing cash expense': 'মার্কেটিং নগদ ব্যয়',
    'Late fine manually applied': 'বিলম্ব ফি ম্যানুয়ালি যোগ করা হয়েছে',
    'Payment Voided': 'পেমেন্ট বাতিল',
    'Voided': 'বাতিল',
    'Posted': 'কার্যকর',
    'pcs': 'পিস',
    'Recorded': 'রেকর্ডকৃত',
    'Cash collection': 'ক্যাশ আদায়',
    'Previous collection': 'পূর্ববর্তী আদায়',
    'Special concession': 'বিশেষ ছাড়',

    // Fee types (same Bangla as FEE_BN in app.js)
    'Monthly Tuition': 'মাসিক বেতন',
    'Semester Fee': 'সেমিস্টার ফি',
    'Exam Form Fill-up': 'পরীক্ষার ফরম ফিলাপ',
    'Admission Fee': 'ভর্তি ফি',
    'Re-Admission Fee': 'পুনঃভর্তি ফি',
    'Lab Fee': 'ল্যাব ফি',
    'Other Fee': 'অন্যান্য ফি',

    // Statuses
    'Planned': 'পরিকল্পিত',
    'Active': 'সক্রিয়',
    'Completed': 'সম্পন্ন',
    'Paused': 'স্থগিত',
    'Pending': 'অপেক্ষমাণ',
    'Approved': 'অনুমোদিত',
    'Rejected': 'প্রত্যাখ্যাত',
    'Valid': 'বৈধ',
    'Unmarked': 'অচিহ্নিত',
    'HOLIDAY': 'ছুটি',
    'OFF': 'বন্ধ',
    'NEW': 'নতুন',

    // Admissions
    'Inquiry': 'অনুসন্ধান',
    'Applied': 'আবেদনকৃত',
    'Admitted': 'ভর্তিকৃত',
    'Website': 'ওয়েবসাইট',
    'Facebook': 'ফেসবুক',
    'Phone': 'ফোন',
    'Walk-in': 'সরাসরি আগমন',
    'Referral': 'রেফারেল',

    // Departments & designations
    'Academics': 'একাডেমিক',
    'Accounts': 'অ্যাকাউন্টস',
    'Administration': 'প্রশাসন',
    'Admission': 'ভর্তি',
    'Library': 'লাইব্রেরি',
    'Principal': 'অধ্যক্ষ',
    'Academic Incharge': 'একাডেমিক ইনচার্জ',
    'Head of Department': 'বিভাগীয় প্রধান',
    'Instructor': 'ইনস্ট্রাক্টর',
    'Senior Instructor': 'সিনিয়র ইনস্ট্রাক্টর',
    'Admin Officer': 'অ্যাডমিন অফিসার',
    'Lab Assistant': 'ল্যাব সহকারী',
    'Office Executive': 'অফিস এক্সিকিউটিভ',
    'Librarian': 'লাইব্রেরিয়ান',
    'Lab Technician': 'ল্যাব টেকনিশিয়ান',
    'Lab': 'ল্যাব',

    // Leave & loans
    'Casual': 'নৈমিত্তিক',
    'Sick': 'অসুস্থতাজনিত',
    'Annual': 'বার্ষিক',
    'Disbursement': 'বিতরণ',
    'Installment': 'কিস্তি',
    'Charges': 'চার্জ',

    // Academics
    'Promotion': 'প্রমোশন',
    'Conditional Promotion': 'শর্তসাপেক্ষ প্রমোশন',
    'Diploma Completion': 'ডিপ্লোমা সম্পন্ন',
    'Backlog carried forward': 'ব্যাকলগ পরবর্তী সেমিস্টারে নেওয়া হয়েছে',
    'Result recorded': 'রেজাল্ট রেকর্ড হয়েছে',
    'Manual Correction': 'ম্যানুয়াল সংশোধন',

    // Document custody
    'Other Document': 'অন্যান্য নথি',
    'BTEB Semester Marksheet': 'বিটিইবি সেমিস্টার নম্বরপত্র',
    'Returned to custody': 'পুনরায় জমায় ফেরত',
    'Initial Inventory': 'প্রারম্ভিক মজুদ',

    // Days
    'Sun': 'রবি', 'Mon': 'সোম', 'Tue': 'মঙ্গল', 'Wed': 'বুধ', 'Thu': 'বৃহঃ', 'Fri': 'শুক্র', 'Sat': 'শনি',
    'Sunday': 'রবিবার', 'Monday': 'সোমবার', 'Tuesday': 'মঙ্গলবার', 'Wednesday': 'বুধবার',
    'Thursday': 'বৃহস্পতিবার', 'Friday': 'শুক্রবার', 'Saturday': 'শনিবার',
    'Bangladesh': 'বাংলাদেশ',

    // Money receipt
    'Student Fee Collection Receipt': 'শিক্ষার্থী ফি আদায়ের রসিদ',
    'Consolidated Fee Collection Receipt': 'সমন্বিত ফি আদায়ের রসিদ',
    'MONEY RECEIPT': 'মানি রসিদ',
    'Student Name': 'শিক্ষার্থীর নাম',
    'Student': 'শিক্ষার্থী',
    'Roll': 'রোল',
    'Technology': 'টেকনোলজি',
    'Invoice No': 'ইনভয়েস নং',
    'Fee Description': 'ফি বিবরণ',
    'Date': 'তারিখ',
    'Method': 'পদ্ধতি',
    'Base': 'মূল',
    'Discount': 'ছাড়',
    'Fine': 'জরিমানা',
    'Amount Collected': 'আদায়কৃত টাকা',
    'Reference': 'রেফারেন্স',
    'Note': 'নোট',
    'Invoice': 'ইনভয়েস',
    'Fee Type': 'ফির ধরন',
    'Period': 'সময়কাল',
    'Collected': 'আদায়কৃত',
    'OUTSTANDING INVOICE AMOUNTS (INCLUDING PREVIOUS FINES)': 'বকেয়া ইনভয়েসের পরিমাণ (আগের জরিমানাসহ)',
    'NEW FINE COLLECTED': 'নতুন জরিমানা আদায়',
    'TOTAL COLLECTED': 'মোট আদায়',
    'Unknown': 'অজানা',
    'System-generated receipt. Not an official verified payment certificate.': 'সিস্টেমে তৈরি রসিদ। এটি আনুষ্ঠানিকভাবে যাচাইকৃত পেমেন্ট সনদ নয়।',

    // Student ID card
    'STUDENT IDENTITY CARD': 'শিক্ষার্থী পরিচয়পত্র',
    'STUDENT ID': 'শিক্ষার্থী আইডি',
    'CONFIRMED STUDENT': 'নিশ্চিত শিক্ষার্থী',
    'Semester': 'সেমিস্টার',
    'Session': 'সেশন',
    'Reg. No.': 'রেজি. নং',
    'Blood Group': 'রক্তের গ্রুপ',
    'Guardian': 'অভিভাবক',
    'Emergency Contact': 'জরুরি যোগাযোগ',
    'FRONT SIDE': 'সামনের পিঠ',
    'BACK SIDE': 'পেছনের পিঠ',
    'Issued': 'ইস্যু',
    'Authorized Signatory': 'অনুমোদিত স্বাক্ষরকারী',
    'This card belongs to CPI Management & Technology. Please return it to the institute if found.': 'এই কার্ডটি সিপিআই ম্যানেজমেন্ট অ্যান্ড টেকনোলজির সম্পত্তি। কেউ পেলে অনুগ্রহ করে প্রতিষ্ঠানে ফেরত দিন।',

    // Document custody slip
    'Student Original Document Register': 'শিক্ষার্থীর মূল নথি রেজিস্টার',
    'DOCUMENT HANDOVER ACKNOWLEDGEMENT': 'নথি হস্তান্তরের প্রাপ্তিস্বীকার',
    'DOCUMENT DEPOSIT ACKNOWLEDGEMENT': 'নথি জমার প্রাপ্তিস্বীকার',
    'Reg.': 'রেজি.',
    'Purpose': 'উদ্দেশ্য',
    'Return / Handover': 'ফেরত / হস্তান্তর',
    'Document Deposited': 'নথি জমা',
    'Document': 'নথি',
    'Copy': 'কপি',
    'Document No.': 'নথি নং',
    'Collected By': 'গ্রহণকারী',
    'Received From': 'যার কাছ থেকে গৃহীত',
    'Contact': 'যোগাযোগ',
    'Storage': 'সংরক্ষণস্থান',
    'Responsible Officer': 'দায়িত্বপ্রাপ্ত কর্মকর্তা',
    'Verification': 'যাচাই',
    'Authority': 'কর্তৃপক্ষ',
    'Remarks': 'মন্তব্য',
    'Recipient Signature': 'গ্রহীতার স্বাক্ষর',
    'Depositor Signature': 'জমাদানকারীর স্বাক্ষর',
    'Authorized Office Signature': 'অনুমোদিত অফিস স্বাক্ষর',
    'The listed documents have been handed over to the named recipient after verification.': 'তালিকাভুক্ত নথিগুলো যাচাইয়ের পর উল্লিখিত গ্রহীতার কাছে হস্তান্তর করা হয়েছে।',
    'The listed physical documents have been received into institute custody.': 'তালিকাভুক্ত মূল নথিগুলো প্রতিষ্ঠানের জিম্মায় গ্রহণ করা হয়েছে।',
    'System-generated record. Confirm identity, signatures and physical handover in official institutional records.': 'সিস্টেমে তৈরি রেকর্ড। পরিচয়, স্বাক্ষর ও নথি হস্তান্তর প্রতিষ্ঠানের আনুষ্ঠানিক রেকর্ডে নিশ্চিত করুন।',
    'Print / Save as PDF': 'প্রিন্ট / পিডিএফ হিসেবে সেভ',
    'Front and back · standard ID card (85.6 × 54 mm) · use 100% scale': 'সামনে ও পেছনে · আদর্শ আইডি কার্ড (৮৫.৬ × ৫৪ মিমি) · ১০০% স্কেল ব্যবহার করুন',

    // Value lists the design already translates (gender, quota, leave, expense,
    // training, project, inventory and CRM types) — shown raw in some views.
    "Not updated": "তথ্য দেওয়া হয়নি",
    "Employed": "চাকরিরত",
    "Business": "উদ্যোক্তা / ব্যবসা",
    "Business / Entrepreneur": "উদ্যোক্তা / ব্যবসা",
    "Higher Studies": "উচ্চশিক্ষায় অধ্যয়নরত",
    "Seeking Job": "চাকরি খুঁজছেন",
    "Casual Leave": "নৈমিত্তিক",
    "Sick Leave": "অসুস্থতাজনিত",
    "Annual Leave": "বার্ষিক",
    "Unpaid Leave": "বেতনবিহীন",
    "Other Leave": "অন্যান্য",
    "Loans & Installments": "লোন ও কিস্তি",
    "All": "সব",
    "Advanced Certificate": "এডভান্স সার্টিফিকেট",
    "NSDA Training": "এনএসডিএ প্রশিক্ষণ",
    "BTEB Training": "বিটিইবি প্রশিক্ষণ",
    "Other Training": "অন্যান্য স্বল্পমেয়াদি প্রশিক্ষণ",
    "Potential": "সম্ভাব্য কাজ",
    "Proposal": "প্রস্তাব জমা",
    "Proposal Submitted": "প্রস্তাব জমা",
    "Awarded": "কার্যাদেশপ্রাপ্ত",
    "Ongoing": "চলমান",
    "Cancelled": "বাতিল",
    "House Rent": "বাড়ি / ভবন ভাড়া",
    "Teacher Salary": "শিক্ষকদের বেতন",
    "Staff Salary": "কর্মকর্তা-কর্মচারীর বেতন",
    "Utility Charges": "বিদ্যুৎ, পানি, গ্যাস ও ইউটিলিটি",
    "BTEB Expenses": "বিটিইবি-সংক্রান্ত ব্যয়",
    "Internet and Telephone": "ইন্টারনেট ও টেলিফোন",
    "Office Supplies": "অফিস সামগ্রী ও স্টেশনারি",
    "Furniture and Equipment": "আসবাবপত্র ও সরঞ্জাম ক্রয়",
    "Repairs and Maintenance": "মেরামত ও রক্ষণাবেক্ষণ",
    "Lab Materials": "ল্যাব ও শিক্ষা উপকরণ",
    "Marketing and Admissions": "প্রচার ও ভর্তি কার্যক্রম",
    "Travel and Transport": "যাতায়াত ও পরিবহন",
    "Cleaning and Security": "পরিচ্ছন্নতা ও নিরাপত্তা",
    "Other Institutional Expense": "অন্যান্য প্রাতিষ্ঠানিক ব্যয়",
    "Male": "পুরুষ",
    "Female": "মহিলা",
    "General": "সাধারণ",
    "Freedom Fighter": "মুক্তিযোদ্ধা কোটা",
    "Orphan": "এতিম",
    "Disability": "প্রতিবন্ধী",
    "Father": "পিতা",
    "Mother": "মাতা",
    "Course Fee": "কোর্স ফি",
    "Registration Fee": "রেজিস্ট্রেশন ফি",
    "Training Grant": "প্রশিক্ষণ অনুদান",
    "Assessment Fee": "অ্যাসেসমেন্ট ফি",
    "Other Training Income": "অন্যান্য প্রশিক্ষণ আয়",
    "Trainer Honorarium": "প্রশিক্ষক সম্মানী",
    "Training Materials": "প্রশিক্ষণ উপকরণ",
    "Assessment Cost": "অ্যাসেসমেন্ট খরচ",
    "Venue Cost": "ভেন্যু খরচ",
    "Other Training Expense": "অন্যান্য প্রশিক্ষণ ব্যয়",
    "Advance Payment": "অগ্রিম বিল",
    "Running Bill": "চলতি বিল",
    "Final Bill": "চূড়ান্ত বিল",
    "Project Grant": "প্রজেক্ট অনুদান",
    "Other Project Income": "অন্যান্য প্রজেক্ট আয়",
    "Project Materials": "প্রজেক্ট উপকরণ",
    "Labor Cost": "শ্রমিক খরচ",
    "Travel Cost": "যাতায়াত খরচ",
    "Tender Cost": "টেন্ডার খরচ",
    "Other Project Expense": "অন্যান্য প্রজেক্ট ব্যয়",
    "Donations": "অনুদান",
    "Facility Rent": "ভাড়া বাবদ আয়",
    "Service Income": "সেবা বাবদ আয়",
    "Other Income": "অন্যান্য আয়",
    "Operating Expense": "পরিচালন ব্যয়",
    "Office Expense": "অফিস খরচ",
    "Other Expense": "অন্যান্য ব্যয়",
    "Lab Equipment": "ল্যাব ইকুইপমেন্ট",
    "Lab Consumables": "ল্যাব কনজ্যুমেবল",
    "Training Kits": "ট্রেনিং কিট",
    "Electrical & Electronics": "ইলেকট্রিক্যাল ও ইলেকট্রনিক্স",
    "Mechanical & Tools": "মেকানিক্যাল ও টুলস",
    "Marketing Gifts": "মার্কেটিং গিফট",
    "Opening": "প্রারম্ভিক স্টক",
    "Purchase": "ক্রয় / স্টক গ্রহণ",
    "Return": "ফেরত",
    "Diploma Admission": "ডিপ্লোমা ভর্তি",
    "Training Promotion": "সার্টিফিকেট/ট্রেনিং",
    "Project & Development": "প্রজেক্ট ও ডেভেলপমেন্ট",
    "Institutional Relationship": "প্রাতিষ্ঠানিক সম্পর্ক",
    "Others": "অন্যান্য",
    "New": "নতুন",
    "Contacted": "যোগাযোগ হয়েছে",
    "Interested": "আগ্রহী",
    "Follow-up": "ফলোআপ",
    "Converted": "সম্পন্ন/ভর্তি",
    "Not Interested": "আগ্রহী নয়",
    "Email": "ইমেইল",
    "WhatsApp": "হোয়াটসঅ্যাপ",
    "SMS": "এসএমএস",
    "Visit": "সরাসরি সাক্ষাৎ",
    "Facebook Boost": "ফেসবুক বুস্টিং",
    "Gift": "গিফট",
    "Event": "ইভেন্ট",
    "Role": "রোল",
    "status updated": "স্ট্যাটাস হালনাগাদ",
    "Upcoming": "পরিকল্পিত",
  };

  // "Label: value" style text whose value part is data.
  const RULES = [
    [/^BDT\s?([\d,.\-+]+)$/, (m) => '৳' + m[1]],
    [/^Issued: (.+)$/, (m) => 'ইস্যু: ' + m[1]],
    [/^([০-৯\d.,]+) pcs$/, (m) => m[1] + ' পিস'],
    [/^A single transaction settled (\d+) selected invoices\. .*$/,
      (m) => `একটি লেনদেনে নির্বাচিত ${m[1]}টি ইনভয়েস পরিশোধ করা হয়েছে। আগে যোগ করা ইনভয়েসভিত্তিক জরিমানা বকেয়ার মধ্যে ধরা আছে; উপরের নতুন জরিমানা শুধু প্রবেশ করালে নেওয়া হয়।`],
  ];

  const SEP = /(\s+·\s+|\s+\/\s+|\s+•\s+|:\s+|\s*\(\s*|\s*\)\s*)/;
  const ATTRS = ['placeholder', 'title', 'aria-label', 'alt'];

  function isBn() {
    try { return typeof lang !== 'undefined' && lang === 'bn'; } catch (_) { return false; }
  }

  function translate(text) {
    const core = text.trim();
    if (!core || !/[A-Za-z]/.test(core)) return null;
    if (Object.prototype.hasOwnProperty.call(DICT, core)) return text.replace(core, DICT[core]);
    for (const [re, fn] of RULES) {
      const m = core.match(re);
      if (m) return text.replace(core, fn(m));
    }
    const parts = core.split(SEP);
    if (parts.length < 2) return null;
    let changed = false;
    const out = parts.map((p) => {
      if (!p || SEP.test(p)) return p;
      if (Object.prototype.hasOwnProperty.call(DICT, p)) { changed = true; return DICT[p]; }
      for (const [re, fn] of RULES) {
        const m = p.match(re);
        if (m) { changed = true; return fn(m); }
      }
      return p;
    });
    return changed ? text.replace(core, out.join('')) : null;
  }

  function localize(root) {
    if (!root || !isBn()) return;
    const doc = root.ownerDocument || root;
    if (root.nodeType === 3) { const t = translate(root.nodeValue); if (t !== null) root.nodeValue = t; return; }
    if (root.nodeType !== 1 && root.nodeType !== 9 && root.nodeType !== 11) return;
    const walker = doc.createTreeWalker(root, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT);
    let n = root.nodeType === 1 ? root : walker.nextNode();
    while (n) {
      if (n.nodeType === 1) {
        const tag = n.tagName;
        if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'TEXTAREA' || n.hasAttribute('data-no-i18n')) {
          n = nextSkipping(walker, n);
          continue;
        }
        if (tag === 'OPTION' && !n.hasAttribute('value')) n.setAttribute('value', n.textContent);
        for (const a of ATTRS) {
          if (n.hasAttribute(a)) { const t = translate(n.getAttribute(a)); if (t !== null) n.setAttribute(a, t); }
        }
      } else {
        const t = translate(n.nodeValue);
        if (t !== null) n.nodeValue = t;
      }
      n = walker.nextNode();
    }
  }

  function nextSkipping(walker, el) {
    let n = walker.nextNode();
    while (n && el.contains(n)) n = walker.nextNode();
    return n;
  }

  /** Translate a full HTML document/fragment string (print windows, downloads). */
  function localizeHtml(html) {
    if (!isBn() || !html) return html;
    const isDoc = /^\s*<!doctype/i.test(html);
    const doc = new DOMParser().parseFromString(html, 'text/html');
    localize(isDoc ? doc.documentElement : doc.body);
    if (isDoc) {
      doc.documentElement.setAttribute('lang', 'bn');
      return '<!DOCTYPE html>' + doc.documentElement.outerHTML;
    }
    return doc.body.innerHTML;
  }

  /** Display value for a stored English term (data stays English). */
  function term(v) {
    return isBn() && Object.prototype.hasOwnProperty.call(DICT, v) ? DICT[v] : v;
  }

  const observer = new MutationObserver((records) => {
    if (!isBn()) return;
    for (const r of records) {
      if (r.type === 'childList') r.addedNodes.forEach(localize);
      else if (r.type === 'attributes' && ATTRS.includes(r.attributeName)) {
        const v = r.target.getAttribute(r.attributeName);
        const t = v === null ? null : translate(v);
        if (t !== null && t !== v) r.target.setAttribute(r.attributeName, t);
      }
    }
  });

  function start() {
    observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ATTRS });
    localize(document.body);
  }

  window.CPII18n = { DICT, translate, localize, localizeHtml, term, start };
})();
