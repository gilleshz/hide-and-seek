package fr.gshz.hideandseek.feature.lobby

import fr.gshz.hideandseek.core.model.ErrorType
import fr.gshz.hideandseek.domain.model.Edition
import fr.gshz.hideandseek.domain.model.GameSize
import fr.gshz.hideandseek.domain.model.LeaderboardEntry
import fr.gshz.hideandseek.domain.model.Player
import fr.gshz.hideandseek.domain.model.RoundStatus
import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.Side

data class LobbyUiState(
    val gameUuid: String = "",
    val apiUrl: String = "",
    val gameJoinCode: String? = null,
    val qrPayload: String? = null,
    val gameName: String = "",
    val gameSize: GameSize? = null,
    val gameEdition: Edition? = null,
    val customRules: Set<CustomRule> = emptySet(),
    val roster: List<Player> = emptyList(),
    val mySide: Side? = null,
    val roundStatus: RoundStatus? = null,
    val isStartingRound: Boolean = false,
    val isLoading: Boolean = true,
    val error: ErrorType? = null,
    val errorDetail: String? = null,
    val errorKey: String? = null,
    val errorArgs: Map<String, String>? = null,
    val hasBoundary: Boolean = false,
    val isCreatingRound: Boolean = false,
    val isStoppingRound: Boolean = false,
    val isLeaving: Boolean = false,
    val isDeleting: Boolean = false,
    val isHost: Boolean = false,
    val navigatedHome: Boolean = false,
    val hidingTimeMinutesInput: String = "",
    val leaderboard: List<LeaderboardEntry> = emptyList(),
    val playerMenuTarget: Player? = null,
    val removeConfirmTarget: Player? = null,
    val isRemovingPlayer: Boolean = false,
    val removePlayerError: ErrorType? = null,
    val removePlayerErrorKey: String? = null,
    val locationDisclosureAccepted: Boolean = false,
    val hasUnreadChat: Boolean = false,
) {
    val isSpectator: Boolean get() = mySide == Side.Spectator
    val canStartRound: Boolean
        get() = roundStatus == RoundStatus.Lobby && !isStartingRound && (!isSpectator || isHost)
    val allPlayersChoseSide: Boolean get() = roster.isNotEmpty() && roster.all { it.side != null }
    val canCreateNewRound: Boolean get() = roundStatus == RoundStatus.Ended && (!isSpectator || isHost)
    val canStopRound: Boolean
        get() = (roundStatus == RoundStatus.Hiding || roundStatus == RoundStatus.Seeking) && !isSpectator
    val showRolesLocked: Boolean get() = roundStatus != null && roundStatus != RoundStatus.Lobby
    val hidingTimeMinutes: Int? get() = hidingTimeMinutesInput.toIntOrNull()
    val hasLeaderboard: Boolean get() = leaderboard.isNotEmpty()

    fun canChoose(role: Side): Boolean = when {
        roundStatus == RoundStatus.Lobby -> true
        mySide == role -> true
        mySide != null -> false
        roundStatus == RoundStatus.Hiding || roundStatus == RoundStatus.Seeking -> role != Side.Hider
        else -> false
    }
}
