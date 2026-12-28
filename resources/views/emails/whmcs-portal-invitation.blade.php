<p>Hello {{ $recipientName }},</p>

<p>Your existing Oathost customer account is ready to use with the new customer portal.</p>

<p><a href="{{ $invitationUrl }}">Set your portal password</a></p>

<p>For your protection, you will enter a one-time code sent to this email address before your password is saved. This invitation expires in {{ $expiresInDays }} days.</p>

<p>If you did not expect this message, you can ignore it. No password has been set or changed.</p>
