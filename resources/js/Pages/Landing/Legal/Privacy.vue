<script setup>
import LegalPage from '@/Components/Landing/LegalPage.vue';
</script>

<template>
    <LegalPage title="Privacy Policy" updated="5 December 2026">
        <h2>1. Who we are</h2>
        <p>
            Syntexis provides a data integration and insight service. This policy explains what we
            collect, why, and what you can do about it. It covers this website and the application at
            the app subdomain.
        </p>

        <h2>2. Two different roles</h2>
        <p>
            <strong>As a visitor or account holder</strong>, we are the controller of the account and
            billing information you give us.
        </p>
        <p>
            <strong>For the data you connect</strong>, you are the controller and we are a processor:
            we handle that data only to provide the Service to you, on your instructions. It is not
            used to train models for other customers, and it is not sold.
        </p>

        <h2>3. What we collect</h2>
        <ul>
            <li><strong>Account details</strong> — name, email, workspace membership, settings.</li>
            <li><strong>Billing details</strong> — handled by our payment processor; we store plan and subscription status, not card numbers.</li>
            <li><strong>Enquiries</strong> — the name, email, company and message you submit through the contact form, plus the IP address the submission came from.</li>
            <li><strong>Connected data</strong> — the records pulled from sources you connect, stored to run pipelines and produce insights for you.</li>
            <li><strong>Usage data</strong> — pipeline runs, copilot requests, and error logs, used to operate and secure the Service.</li>
        </ul>

        <h2>4. Why we process it</h2>
        <ul>
            <li>To provide the Service you asked for (performance of our contract).</li>
            <li>To bill you and prevent fraud (contract and legal obligation).</li>
            <li>To reply to enquiries and provide support (legitimate interest).</li>
            <li>To keep the Service secure and reliable (legitimate interest).</li>
        </ul>

        <h2>5. Credentials for connected sources</h2>
        <p>
            Connection credentials you supply are used only to reach the source you configured and
            for no other purpose. You can revoke a connection at any time, which stops further
            access. A read-only account on your side is enough — Syntexis does not need write
            access to your systems.
        </p>

        <h2>6. AI processing</h2>
        <p>
            Copilot and analysis features send relevant excerpts of your data to an AI provider in
            order to generate a response. A workspace can supply its own provider; where it does
            not, it uses Syntexis's managed provider, backed by Cloudflare Workers AI, under a
            daily request cap, unless an admin turns managed AI off. That provider processes the
            excerpts to answer the request. If neither is available, those features are
            unavailable rather than silently failing.
        </p>

        <h2>7. Sharing</h2>
        <p>
            We share data with service providers who help us operate the Service — hosting, email
            delivery, payment processing, and the AI provider in use for your workspace (your own,
            or our managed provider where you have not configured one) — under contracts that limit
            their use of it to providing that service. We do not sell personal data.
        </p>

        <h2>8. Retention</h2>
        <p>
            Account and workspace data is kept while the workspace exists, then deleted or
            anonymised. Uploaded files are pruned when no connection or pipeline references them.
            AI usage logs are retained for a limited window and then deleted. Enquiries are kept
            while the resulting conversation is active.
        </p>

        <h2>9. Cookies and sessions</h2>
        <p>
            We use a session cookie to keep you signed in. In production this cookie is scoped to the
            registrable domain so that it works across this site and the application subdomain. We
            do not use advertising cookies.
        </p>

        <h2>10. Your rights</h2>
        <p>
            Depending on where you live, you may have the right to access, correct, export, or delete
            your personal data, to object to certain processing, and to lodge a complaint with your
            local authority. Requests can be made through the contact page; account deletion is
            available in settings.
        </p>

        <h2>11. Security</h2>
        <p>
            Access is authenticated and authorised per workspace, access to a connected source is
            limited to the connection that owns it, and actions on connections and pipelines are
            written to an audit log. No system is perfectly secure, but we take these measures
            seriously and will notify affected users of a breach where the law requires it.
        </p>

        <h2>12. Children</h2>
        <p>
            The Service is a business tool and is not directed at children. We do not knowingly
            collect data from anyone under 16.
        </p>

        <h2>13. Contact</h2>
        <p>
            Privacy questions can be sent through the contact page on this site.
        </p>
    </LegalPage>
</template>
