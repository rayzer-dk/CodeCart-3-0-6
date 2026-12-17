<?php
class ModelCatalogSearchQuery extends Model {
	public function getQueries($days, $zero_only, $start, $limit, int $store_id = 0, string $sort = '', string $order = 'DESC', int $language_id = 0) {
		$sql = "SELECT language_id, MAX(query_text) AS query_text, SUM(searches) AS searches, SUM(zero_results) AS zero_results, SUM(corrected) AS corrected, MAX(corrected_to) AS corrected_to, MAX(day) AS last_day FROM `" . DB_PREFIX . "codecart_search_query` WHERE store_id = " . $store_id . ($language_id > 0 ? " AND language_id = " . $language_id : "") . " AND day >= DATE_SUB(CURDATE(), INTERVAL " . (int)$days . " DAY) GROUP BY language_id, query_hash";

		if ($zero_only) {
			$sql .= " HAVING SUM(zero_results) > 0";
		}

		$columns = array('query'=>'query_text','language'=>'language_id','searches'=>'searches','zero'=>'zero_results','found'=>'(SUM(searches)-SUM(zero_results))','corrected'=>'corrected','last'=>'last_day');
		$column = $columns[$sort] ?? ($zero_only ? 'zero_results' : 'searches');
		$direction = $order === 'ASC' ? 'ASC' : 'DESC';
		$sql .= " ORDER BY " . $column . " " . $direction . ", query_text ASC, language_id ASC, query_hash ASC LIMIT " . max(0,(int)$start) . ", " . max(1,min(100,(int)$limit));

		return \CodeCart\Core\SearchStats::query($this->db, $sql)->rows;
	}

	public function getTotalQueries($days, $zero_only, int $store_id = 0, int $language_id = 0) {
		$sql = "SELECT COUNT(*) AS total FROM (SELECT language_id, query_hash FROM `" . DB_PREFIX . "codecart_search_query` WHERE store_id = " . $store_id . ($language_id > 0 ? " AND language_id = " . $language_id : "") . " AND day >= DATE_SUB(CURDATE(), INTERVAL " . (int)$days . " DAY) GROUP BY language_id, query_hash" . ($zero_only ? " HAVING SUM(zero_results) > 0" : "") . ") grouped";

		return (int)\CodeCart\Core\SearchStats::query($this->db, $sql)->row['total'];
	}

	public function clear(int $store_id) {
		\CodeCart\Core\SearchStats::query($this->db, "DELETE FROM `" . DB_PREFIX . "codecart_search_query` WHERE store_id = " . $store_id);
	}
}
