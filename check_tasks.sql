SELECT task_id, status, fusion_status, 
       LENGTH(raw_correct) as correct_len,
       LENGTH(raw_paddle_vl) as paddle_len,
       LENGTH(raw_paper_cut) as paper_len,
       LENGTH(raw_doc_analysis) as doc_len,
       created_at 
FROM rf_addon_tutor_task 
ORDER BY created_at DESC 
LIMIT 5;
