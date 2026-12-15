with PRET as (
    select m.ACCOUNT_NUMBER, m.BRANCH_CODE, m.CUSTOMER_ID, m.PRIMARY_APPLICANT_NAME, m.PRODUCT_CODE,
           m.AMOUNT_DISBURSED, m.ACCOUNT_STATUS, m.USER_DEFINED_STATUS, m.DR_PROD_AC
    from CFSFCUBS145.CLTB_ACCOUNT_MASTER m
    where m.ACCOUNT_NUMBER = :NUMERO_PRET
),
ECH as (
    select s.COMPONENT_NAME, s.SCHEDULE_ST_DATE, s.SCHEDULE_DUE_DATE,
           greatest(nvl(s.AMOUNT_DUE, 0) - nvl(s.AMOUNT_SETTLED, 0), 0) as RESTE,
           nvl(s.AMOUNT_DUE, 0) as DU
    from CFSFCUBS145.CLTB_ACCOUNT_SCHEDULES s
    join PRET p on p.ACCOUNT_NUMBER = s.ACCOUNT_NUMBER
    where s.COMPONENT_NAME <> 'GUAR_DEPO'
),
SYNTHESE as (
    select
        sum(case when COMPONENT_NAME = 'PRINCIPAL' then RESTE else 0 end) as ENCOURS_PRINCIPAL,
        sum(case when COMPONENT_NAME = 'MAIN_INT' and SCHEDULE_DUE_DATE <= trunc(sysdate) then RESTE else 0 end)
          + sum(case when COMPONENT_NAME = 'MAIN_INT' and SCHEDULE_ST_DATE < trunc(sysdate) and SCHEDULE_DUE_DATE > trunc(sysdate)
                          and SCHEDULE_DUE_DATE > SCHEDULE_ST_DATE
                     then round(RESTE * (trunc(sysdate) - SCHEDULE_ST_DATE) / (SCHEDULE_DUE_DATE - SCHEDULE_ST_DATE)) else 0 end) as INTERETS_DUS,
        sum(case when COMPONENT_NAME not in ('PRINCIPAL', 'MAIN_INT') and SCHEDULE_DUE_DATE <= trunc(sysdate) then RESTE else 0 end) as PENALITES_ECHEANCIER,
        sum(case when SCHEDULE_DUE_DATE < trunc(sysdate) then RESTE else 0 end) as IMPAYES,
        count(distinct case when COMPONENT_NAME in ('PRINCIPAL', 'MAIN_INT') and SCHEDULE_DUE_DATE < trunc(sysdate) and RESTE > 0 then SCHEDULE_DUE_DATE end) as NB_ECHEANCES_IMPAYEES,
        min(case when SCHEDULE_DUE_DATE > trunc(sysdate) and RESTE > 0 then SCHEDULE_DUE_DATE end) as PROCHAINE_ECHEANCE
    from ECH
),
COMPTES as (
    select a.CUST_AC_NO, a.ACCOUNT_CLASS,
           case
               when a.ACCOUNT_CLASS in ('25332', '25302', '25337', '25338', '25346', '253PGC') then 'PEP'
               when a.ACCOUNT_CLASS in ('254510', '254520', '254530', '254540', '254550', '254560') then 'DEPOT'
               when a.CUST_AC_NO = p.DR_PROD_AC then 'REMB'
           end as NATURE,
           nvl(a.ACY_CURR_BALANCE, 0) as SOLDE,
           nvl(b.ACY_BLOCKED_AMT, 0) + nvl(b.ACY_ECA_BLOCKED_AMT, 0) as BLOQUE,
           case
               when a.AC_STAT_FROZEN = 'Y' or a.AC_STAT_NO_DR = 'Y' or a.AC_STAT_BLOCK = 'Y' then 0
               else greatest(nvl(b.ACY_WITHDRAWABLE_BAL, nvl(a.ACY_CURR_BALANCE, 0)), 0)
           end as MOBILISABLE
    from CFSFCUBS145.STTM_CUST_ACCOUNT a
    join PRET p on p.CUSTOMER_ID = a.CUST_NO
    left join CFSFCUBS145.STTM_ACCOUNT_BALANCE b on b.CUST_AC_NO = a.CUST_AC_NO
    where a.RECORD_STAT = 'O'
),
SOLDES as (
    select
        max(case when NATURE = 'REMB' then SOLDE end) as SOLDE_COMPTE_REMB,
        nvl(sum(case when NATURE = 'REMB' then MOBILISABLE end), 0) as REMB_MOBILISABLE,
        listagg(case when NATURE = 'PEP' then CUST_AC_NO end, ', ') within group (order by CUST_AC_NO) as COMPTES_PEP,
        nvl(sum(case when NATURE = 'PEP' then SOLDE end), 0) as PEP_SOLDE,
        nvl(sum(case when NATURE = 'PEP' then BLOQUE end), 0) as PEP_BLOQUE,
        nvl(sum(case when NATURE = 'PEP' then MOBILISABLE end), 0) as PEP_MOBILISABLE,
        listagg(case when NATURE = 'DEPOT' then CUST_AC_NO end, ', ') within group (order by CUST_AC_NO) as COMPTES_DEPOT,
        nvl(sum(case when NATURE = 'DEPOT' then SOLDE end), 0) as DEPOT_SOLDE,
        nvl(sum(case when NATURE = 'DEPOT' then BLOQUE end), 0) as DEPOT_BLOQUE,
        nvl(sum(case when NATURE = 'DEPOT' then MOBILISABLE end), 0) as DEPOT_MOBILISABLE
    from COMPTES
),
AUTRES as (
    select count(distinct m.ACCOUNT_NUMBER) as AUTRES_CREDITS,
           nvl(sum(greatest(nvl(s.AMOUNT_DUE, 0) - nvl(s.AMOUNT_SETTLED, 0), 0)), 0) as AUTRES_ENCOURS
    from CFSFCUBS145.CLTB_ACCOUNT_MASTER m
    join PRET p on p.CUSTOMER_ID = m.CUSTOMER_ID and m.ACCOUNT_NUMBER <> p.ACCOUNT_NUMBER
    left join CFSFCUBS145.CLTB_ACCOUNT_SCHEDULES s on s.ACCOUNT_NUMBER = m.ACCOUNT_NUMBER and s.COMPONENT_NAME = 'PRINCIPAL'
    where m.ACCOUNT_STATUS = 'A'
),
CALCUL as (
    select p.*, sy.*, so.*, au.*,
           nvl(sy.PENALITES_ECHEANCIER, 0) as PENALITES_FRAIS,
           nvl(sy.ENCOURS_PRINCIPAL, 0) + nvl(sy.INTERETS_DUS, 0) + nvl(sy.PENALITES_ECHEANCIER, 0) as BESOIN,
           so.REMB_MOBILISABLE + so.PEP_MOBILISABLE + so.DEPOT_MOBILISABLE as DISPO
    from PRET p
    cross join SYNTHESE sy
    cross join SOLDES so
    cross join AUTRES au
)
select
    c.ACCOUNT_NUMBER as NO_PRET,
    c.BRANCH_CODE as CODE_AGENCE,
    br.BRANCH_NAME as AGENCE,
    c.CUSTOMER_ID as MATRICULE,
    nvl(cu.CUSTOMER_NAME1, c.PRIMARY_APPLICANT_NAME) as NOM_CLIENT,
    nvl(cp.MOBILE_NUMBER, cp.TELEPHONE) as TELEPHONE,
    nvl(pr.PRODUCT_DESC, c.PRODUCT_CODE) as TYPE_CREDIT,
    c.AMOUNT_DISBURSED as MONTANT_INITIAL,
    case c.ACCOUNT_STATUS when 'A' then 'Actif' when 'L' then 'Soldé' when 'V' then 'Annulé' else c.ACCOUNT_STATUS end
      || ' · ' ||
    case
        when c.USER_DEFINED_STATUS = 'NORM' then 'Normal'
        when c.USER_DEFINED_STATUS = 'IMPA' then 'Impayé'
        when c.USER_DEFINED_STATUS like 'DCL%' then 'Douteux / contentieux (' || c.USER_DEFINED_STATUS || ')'
        when c.USER_DEFINED_STATUS = 'IMMO' then 'Immobilisé'
        else c.USER_DEFINED_STATUS
    end as STATUT_PRET,
    to_char(c.PROCHAINE_ECHEANCE, 'DD/MM/YYYY') as DATE_PROCHAINE_ECHEANCE,
    nvl(c.ENCOURS_PRINCIPAL, 0) as ENCOURS_PRINCIPAL,
    nvl(c.INTERETS_DUS, 0) as INTERETS_DUS,
    c.PENALITES_FRAIS,
    c.BESOIN as MONTANT_A_SOLDER,
    nvl(c.IMPAYES, 0) as IMPAYES,
    nvl(c.NB_ECHEANCES_IMPAYEES, 0) as NB_ECHEANCES_IMPAYEES,
    c.DR_PROD_AC as COMPTE_CLIENT,
    c.SOLDE_COMPTE_REMB,
    c.REMB_MOBILISABLE,
    c.COMPTES_PEP,
    c.PEP_SOLDE,
    c.PEP_BLOQUE,
    c.PEP_MOBILISABLE,
    c.COMPTES_DEPOT,
    c.DEPOT_SOLDE,
    c.DEPOT_BLOQUE,
    c.DEPOT_MOBILISABLE,
    c.DISPO as DISPONIBILITES,
    case
        when c.BESOIN is null then 'IMPOSSIBLE'
        when c.DISPO > c.BESOIN then 'SUFFISANTE'
        when c.DISPO = c.BESOIN then 'EXACTE'
        else 'INSUFFISANTE'
    end as COUVERTURE,
    greatest(c.DISPO - c.BESOIN, 0) as RELIQUAT,
    greatest(c.BESOIN - c.DISPO, 0) as DEFICIT,
    least(c.PEP_MOBILISABLE + c.DEPOT_MOBILISABLE, greatest(c.DISPO - c.BESOIN, 0)) as MONTANT_LIBERABLE,
    c.AUTRES_CREDITS,
    c.AUTRES_ENCOURS
from CALCUL c
left join CFSFCUBS145.STTM_BRANCH br on br.BRANCH_CODE = c.BRANCH_CODE
left join CFSFCUBS145.STTM_CUSTOMER cu on cu.CUSTOMER_NO = c.CUSTOMER_ID
left join CFSFCUBS145.STTM_CUST_PERSONAL cp on cp.CUSTOMER_NO = c.CUSTOMER_ID
left join CFSFCUBS145.CLTM_PRODUCT pr on pr.PRODUCT_CODE = c.PRODUCT_CODE
