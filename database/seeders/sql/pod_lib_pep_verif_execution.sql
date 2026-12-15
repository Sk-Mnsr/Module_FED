select
    e.TRN_REF_NO as REF_TROUVEE,
    to_char(max(e.TRN_DT), 'DD/MM/YYYY') as DATE_ECRITURE,
    sum(case when e.DRCR_IND = 'D' and (e.AC_NO like '253%' or e.AC_NO like '254%') then e.LCY_AMOUNT else 0 end) as MONTANT_DEBITE_GARANTIE,
    case when min(e.AUTH_STAT) = 'A' then 'OUI' else 'NON' end as ECRITURE_AUTORISEE
from CFSFCUBS145.ACVW_ALL_AC_ENTRIES e
where e.TRN_REF_NO = :REF_FLEXCUBE
  and e.AC_NO in (select a.CUST_AC_NO from CFSFCUBS145.STTM_CUST_ACCOUNT a where a.CUST_NO = :MATRICULE_CLIENT)
group by e.TRN_REF_NO
