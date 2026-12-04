# -*- coding: utf-8 -*-
"""Пул 3c: независимые эталонные расчёты финансовых калькуляторов.
Формулы воспроизведены по тексту страниц (описания tool-meta), НЕ чтением JS.
Вывод: JSON-строки результатов для сверки с _golden/cases.json.
Запуск: py -3.14 _tools/golden/run_golden.py
"""
import io, json, sys

sys.stdout.reconfigure(encoding='utf-8')

def fmt2(x):
    return round(x + 1e-9, 2)

def annuity_pay(S, rate, n):
    """Аннуитетный платёж: S*r/(1-(1+r)^-n), r=rate/100/12."""
    if n <= 0:
        return S
    r = rate / 100 / 12
    if r <= 0:
        return S / n
    return S * r / (1 - (1 + r) ** -n)

def credit_annuity(sum_, rate, term):
    pay = annuity_pay(sum_, rate, term)
    total = pay * term
    return {"payment": fmt2(pay), "total": fmt2(total), "overpay": fmt2(total - sum_)}

def credit_diff(sum_, rate, term):
    principal = sum_ / term
    first = last = 0.0
    total = 0.0
    r = rate / 100 / 12
    for m in range(1, term + 1):
        bal = sum_ - principal * (m - 1)
        pay = principal + bal * r
        total += pay
        if m == 1:
            first = pay
        if m == term:
            last = pay
    return {"first": fmt2(first), "last": fmt2(last), "total": fmt2(total), "overpay": fmt2(total - sum_)}

def deposit(initial, rate, unit, months_raw, topup, cap, tax):
    months = max(1, int(round(months_raw * 12)) if unit == "years" else int(round(months_raw)))
    monthly_rate = rate / 100 / 12
    balance = initial
    total_interest = 0.0
    for m in range(1, months + 1):
        balance += topup
        inc = 0.0
        if cap == "monthly":
            inc = balance * monthly_rate
        elif cap == "quarterly":
            inc = balance * (rate / 100 / 4) if m % 3 == 0 else 0.0
        elif cap == "yearly":
            inc = balance * (rate / 100) if m % 12 == 0 else 0.0
        else:
            inc = balance * monthly_rate
        if cap == "none":
            total_interest += inc
        else:
            balance += inc
            total_interest += inc
    invested = initial + topup * months
    total = balance + total_interest if cap == "none" else balance
    if tax:
        tax_ = total_interest * 0.13
        total -= tax_
    return {"invested": fmt2(invested), "interest": fmt2(total_interest), "total": fmt2(total)}

def compound_interest(principal, monthly, rate, months):
    r = rate / 100 / 12
    n = months
    if r == 0:
        fv = principal + monthly * n
    else:
        fv = principal * (1 + r) ** n + monthly * ((1 + r) ** n - 1) / r
    contributed = principal + monthly * n
    return {"fv": fmt2(fv), "contributed": fmt2(contributed), "profit": fmt2(fv - contributed)}

def ndfl(income, housing, iis):
    ndfl_ = income * 0.13
    housing_refund = min(housing, 2000000) * 0.13
    iis_refund = min(iis, 400000) * 0.13
    total_refund = min(ndfl_, housing_refund + iis_refund)
    return {"ndfl": fmt2(ndfl_), "housingRefund": fmt2(housing_refund),
            "iisRefund": fmt2(iis_refund), "totalRefund": fmt2(total_refund)}

def vat(amount, target, rate):
    if target == "add":
        vat_ = amount * rate / 100
        base = amount
        total = amount + vat_
    else:
        vat_ = amount * rate / (100 + rate)
        base = amount - vat_
        total = amount
    return {"base": fmt2(base), "vat": fmt2(vat_), "total": fmt2(total)}

def tax_freelancer(income, rate, period):
    months = 12 if period == "year" else 1
    total_income = income * months
    tax = total_income * rate
    over_limit = max(0.0, total_income - 2400000)
    r = {"totalIncome": fmt2(total_income), "tax": fmt2(tax)}
    if over_limit:
        r["overLimit"] = fmt2(over_limit)
    return r

def sick_leave(income, days, tenure, mrot, max_daily):
    avg_daily = income / 730
    min_daily = mrot * 24 / 730
    daily = min(max(avg_daily, min_daily), max_daily)
    pay = daily * days * (tenure / 100)
    return {"daily": fmt2(daily), "pay": fmt2(pay)}

def vacation_pay(salary, basis, days):
    salary = salary / 0.87 if basis == "net" else salary
    avg_daily = salary / 29.3
    amount = avg_daily * days
    ndfl_ = amount * 0.13
    net = amount - ndfl_
    return {"salary": fmt2(salary), "avgDaily": fmt2(avg_daily), "amount": fmt2(amount),
            "ndfl": fmt2(ndfl_), "net": fmt2(net)}

def salary_delay(sum_, rate, days, div):
    return {"comp": fmt2(sum_ * (rate / 100 / div) * days)}

def penalty(debt, rate, days, coeff):
    if coeff == "300":
        per = rate / 100 / 300
    elif coeff == "150":
        per = rate / 100 / 150
    else:
        per = rate / 100 / 365
    return {"penalty": fmt2(debt * per * days)}

def average_earnings(income, days, tenure, sick_days):
    daily = income / days
    monthly = daily * 30.4
    benefit = daily * sick_days * (tenure / 100) if sick_days > 0 else 0.0
    return {"daily": fmt2(daily), "monthly": fmt2(monthly), "benefit": fmt2(benefit)}

def alimony(debt, days, rate):
    return {"penalty": fmt2(debt * (rate / 100) * days)}

def ip_insurance(income, fixed, limit, rate):
    extra = (income - limit) * (rate / 100) if income > limit else 0.0
    return {"extra": fmt2(extra), "total": fmt2(fixed + extra)}

def maternity(mode, income, days, mrot, min_care):
    avg_daily = max(income / 730, mrot * 24 / 730)
    if mode == "care":
        avg_monthly = avg_daily * 30.4
        pay = max(avg_monthly * 0.40, min_care)
        return {"avgDaily": fmt2(avg_daily), "avgMonthly": fmt2(avg_monthly), "pay": fmt2(pay)}
    pay = avg_daily * days
    return {"avgDaily": fmt2(avg_daily), "pay": fmt2(pay)}

def dosrochnoe_shorten(sum_, pay, rate, years, early, start_at):
    """Стратегия «сократить срок»: обязательный платёж прежний, досрочки сокращают срок.
    Возвращает экономию (разницу переплат) и сокращение срока в месяцах (приближённо)."""
    n = int(round(years * 12))
    i = rate / 100 / 12
    pay0 = annuity_pay(sum_, rate, n)
    total0 = pay0 * n
    bal = sum_
    months_used = 0
    total_paid = 0.0
    m = 0
    while bal > 1e-6 and m < n + 200:
        m += 1
        if m >= start_at and early > 0:
            bal -= early
        if bal <= 1e-6:
            months_used = m
            break
        bal *= (1 + i)
        p = pay
        if bal < p:
            p = bal
        bal -= p
        total_paid += p + (early if m >= start_at else 0)
        months_used = m
        if bal <= 1e-6:
            break
    saving = total0 - total_paid
    return {"saving": round(saving), "term_reduction_months": max(0, n - months_used)}

FUNCS = {
    "credit": lambda c: credit_annuity(c["sum"], c["rate"], c["term"]) if c["type"] == "annuity" else credit_diff(c["sum"], c["rate"], c["term"]),
    "deposit": lambda c: deposit(c["initial"], c["rate"], c["unit"], c["months"], c["topup"], c["cap"], c["tax"]),
    "compound-interest": lambda c: compound_interest(c["principal"], c["monthly"], c["rate"], c["months"]),
    "ndfl": lambda c: ndfl(c["income"], c["housing"], c["iis"]),
    "vat": lambda c: vat(c["amount"], c["target"], c["rate"]),
    "tax-freelancer": lambda c: tax_freelancer(c["income"], c["rate"], c["period"]),
    "sick-leave": lambda c: sick_leave(c["income"], c["days"], c["tenure"], c["mrot"], c["maxDaily"]),
    "vacation-pay": lambda c: vacation_pay(c["salary"], c["salaryBasis"], c["days"]),
    "salary-delay": lambda c: salary_delay(c["sum"], c["rate"], c["days"], c["div"]),
    "penalty": lambda c: penalty(c["debt"], c["rate"], c["days"], c["coeff"]),
    "average-earnings": lambda c: average_earnings(c["income"], c["days"], c["tenure"], c["sickDays"]),
    "alimony": lambda c: alimony(c["debt"], c["days"], c["rate"]),
    "ip-insurance": lambda c: ip_insurance(c["income"], c["fixed"], c["limit"], c["rate"]),
    "maternity": lambda c: maternity(c["mode"], c["income"], c["days"], c["mrot"], c["minCare"]),
    "dosrochnoe": lambda c: dosrochnoe_shorten(c["sum"], c["pay"], c["rate"], c["years"], c["early"], c["startAt"]),
}

def main():
    cases = json.load(io.open(r'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_golden\cases.json', encoding='utf-8'))
    ok_all = True
    print('--- расчёт эталонов Python и запись в cases.json ---')
    for slug, blk in cases["calculators"].items():
        for case in blk["cases"]:
            if case.get("type") == "error":
                print('ERR  %s (ошибочный ввод: ожидаем сообщение об ошибке)' % case["id"])
                continue
            got = FUNCS[slug](case["input"])
            if got is None:
                print('FAIL %s: расчёт вернул None' % case["id"])
                ok_all = False
                continue
            case["expected"] = got
            print('OK   %s -> %s' % (case["id"], got))
    with io.open(r'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_golden\cases.json', 'w', encoding='utf-8') as f:
        json.dump(cases, f, ensure_ascii=False, indent=2)
    print('\nИТОГ:', 'ALL OK' if ok_all else 'ЕСТЬ ПРОБЛЕМЫ')

if __name__ == '__main__':
    main()
