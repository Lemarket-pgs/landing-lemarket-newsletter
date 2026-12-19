const FREE_EMAIL_DOMAINS = new Set([
	'gmail.com',
	'googlemail.com',
	'icloud.com',
	'me.com',
	'aol.com',
	'protonmail.com',
	'proton.me',
	'gmx.com',
	'yandex.com',
	'zoho.com',
	'mail.com',
	'msn.com'
])

const FREE_EMAIL_PATTERN = /^(yahoo|ymail|hotmail|outlook|live)\.[a-z.]+$/

export function isCorporateEmail(email: string): boolean {
	const domain = email.trim().toLowerCase().split('@')[1]
	if (!domain) return false
	return !FREE_EMAIL_DOMAINS.has(domain) && !FREE_EMAIL_PATTERN.test(domain)
}
