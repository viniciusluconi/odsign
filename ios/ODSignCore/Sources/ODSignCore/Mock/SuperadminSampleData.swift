import Foundation

/// Dados fictícios do painel Super Administrador no modo de demonstração (`-ODSignMock`). Nenhuma pessoa ou empresa real.
extension SampleData {
    public static let superadminSummary = SuperadminSummary(
        kpis: [
            SuperadminKPI(key: "trials", label: "Testes ativos", value: 6, detail: "teste grátis de plano pago"),
            SuperadminKPI(key: "signups", label: "Cadastros", value: 14, detail: "contas novas em 7 dias"),
            SuperadminKPI(key: "active", label: "Contas ativas", value: 87, detail: "enviaram envelopes em 30 dias"),
        ],
        attention: [
            SuperadminAttention(key: "failed_jobs", label: "Tarefas com falha", count: 1, detail: "na fila do servidor", tone: "danger"),
        ],
        totals: SuperadminTotals(accounts: 132, accountsSuspended: 3, users: 418, envelopesToday: 57, envelopesMonth: 1_284, signupsToday: 2)
    )

    public static let serverHealth = ServerHealth(
        cpu: ServerResource(percent: 12.4, cores: 4),
        memory: ServerResource(percent: 43.9, usedMb: 7_020, totalMb: 15_992),
        disk: ServerResource(percent: 82.3, usedGb: 158.6, totalGb: 192.7),
        failedJobs: 1
    )

    static func superadminUsers(now: Date = Date()) -> [SuperadminUser] {
        let aurora = SuperadminAccountRef(id: 3, name: "Estúdio Aurora Arquitetura")
        let vertice = SuperadminAccountRef(id: 4, name: "Grupo Vértice")
        let atrio = SuperadminAccountRef(id: 5, name: "Imobiliária Átrio")
        let cafe = SuperadminAccountRef(id: 6, name: "Café Brasília")
        return [
            SuperadminUser(id: 21, name: "Marina Costa", email: "marina@estudioaurora.com.br", role: "admin", roleLabel: "Administrador", status: "active", account: aurora, lastLoginAt: date(-0.1, from: now), createdAt: date(-210, from: now), phone: "(11) 98765-1200", envelopesSent: 186, devices: 2, webUrl: "https://app.odsign.com.br/superadmin/usuarios/21"),
            SuperadminUser(id: 22, name: "Rafael Nunes", email: "rafael@estudioaurora.com.br", role: "user", roleLabel: "Usuário", status: "active", account: aurora, lastLoginAt: date(-2, from: now), createdAt: date(-150, from: now), phone: nil, envelopesSent: 41, devices: 0, webUrl: "https://app.odsign.com.br/superadmin/usuarios/22"),
            SuperadminUser(id: 23, name: "Bruno Lima", email: "bruno@grupovertice.com.br", role: "admin", roleLabel: "Administrador", status: "active", account: vertice, lastLoginAt: date(-0.5, from: now), createdAt: date(-95, from: now), phone: "(21) 99876-5432", envelopesSent: 77, devices: 1, webUrl: "https://app.odsign.com.br/superadmin/usuarios/23"),
            SuperadminUser(id: 24, name: "Helena Rocha", email: "helena.rocha@imobiliariaatrio.com.br", role: "admin", roleLabel: "Administrador", status: "active", account: atrio, lastLoginAt: date(-6, from: now), createdAt: date(-60, from: now), phone: nil, envelopesSent: 12, devices: 1, webUrl: "https://app.odsign.com.br/superadmin/usuarios/24"),
            SuperadminUser(id: 25, name: "Marcos Teixeira", email: "marcos@cafebrasilia.com.br", role: "admin", roleLabel: "Administrador", status: "blocked", account: cafe, lastLoginAt: date(-40, from: now), createdAt: date(-120, from: now), phone: nil, envelopesSent: 3, devices: 0, webUrl: "https://app.odsign.com.br/superadmin/usuarios/25"),
        ]
    }

    static func superadminAccounts(now: Date = Date()) -> [SuperadminAccount] {
        let users = superadminUsers(now: now)
        func account(_ id: Int, _ name: String, _ email: String, status: String, months: Int, total: Int, created: Double) -> SuperadminAccount {
            let members = users.filter { $0.account?.id == id }
            let situation = status == "suspended" ? SuperadminSituation(label: "Suspensa", tone: "danger", reason: "pela equipe") : SuperadminSituation(label: "Ativa", tone: "success", reason: nil)
            return SuperadminAccount(
                id: id, name: name, email: email, document: nil, status: status, usersCount: members.count, envelopesMonth: months,
                situation: situation, createdAt: date(created, from: now), envelopesTotal: total,
                lastActivityAt: members.compactMap(\.lastLoginAt).max(), suspendedAt: status == "suspended" ? date(-10, from: now) : nil,
                users: members, webUrl: "https://app.odsign.com.br/superadmin/contas/\(id)"
            )
        }
        return [
            account(3, "Estúdio Aurora Arquitetura", "contato@estudioaurora.com.br", status: "active", months: 34, total: 227, created: -210),
            account(4, "Grupo Vértice", "financeiro@grupovertice.com.br", status: "active", months: 18, total: 77, created: -95),
            account(5, "Imobiliária Átrio", "contato@imobiliariaatrio.com.br", status: "active", months: 4, total: 12, created: -60),
            account(6, "Café Brasília", "marcos@cafebrasilia.com.br", status: "suspended", months: 0, total: 3, created: -120),
        ]
    }
}
